<?php

namespace App\Support;

use App\Mail\ConvieMail;
use App\Models\Notification;
use Illuminate\Support\Facades\Mail;

/**
 * Sends one template to one recipient on each of its channels, at most once per event.
 *
 * Event handlers never throw for a provider failure: rolling the handler back would
 * also forget the channels that did go out, and the retry would send them twice.
 * Failed channels are recorded instead and retried by `notifications:retry`.
 */
class Notifier
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly Sms $sms) {}

    /**
     * @param  array{user_id?: ?int, email?: ?string, phone?: ?string}  $to
     * @return int number of channels that failed
     */
    public function send(string $template, array $to, array $data, ?string $eventId, bool $secret = false): int
    {
        $message = Messages::build($template, $data);
        $failed = 0;

        foreach (Messages::CHANNELS[$template] as $channel) {
            $recipient = match ($channel) {
                'email' => $to['email'] ?? null,
                'sms' => $to['phone'] ?? null,
                'in_app' => isset($to['user_id']) ? 'user:'.$to['user_id'] : null,
            };

            if (! $recipient) {
                continue;
            }

            $row = $eventId
                ? Notification::firstOrNew(['event_id' => $eventId, 'template' => $template, 'channel' => $channel, 'recipient' => $recipient])
                : new Notification(['template' => $template, 'channel' => $channel, 'recipient' => $recipient]);

            if ($row->status === 'sent') {
                continue;
            }

            $row->fill([
                'user_id' => $to['user_id'] ?? null,
                'subject' => $message['subject'],
                'body' => $secret ? 'Sent. The contents are not stored because they contain a secret.' : implode("\n\n", $message['lines']),
                // Keep what is needed to resend, except for secrets (those are resent by the user asking again).
                'data' => $secret ? null : ['link' => $message['link'], 'payload' => $data],
            ]);

            $failed += $this->deliver($row, $channel, $recipient, $message) ? 0 : 1;
        }

        return $failed;
    }

    /** Retry one failed row from its stored payload. */
    public function retry(Notification $row): bool
    {
        $payload = $row->data['payload'] ?? null;

        if ($payload === null) {
            return false;
        }

        return $this->deliver($row, $row->channel, $row->recipient, Messages::build($row->template, $payload));
    }

    private function deliver(Notification $row, string $channel, string $recipient, array $message): bool
    {
        $row->attempts++;

        try {
            match ($channel) {
                'email' => Mail::to($recipient)->send(new ConvieMail($message['subject'], $message['lines'], $message['action'], $message['code'])),
                'sms' => $this->sms->send($recipient, $message['sms'] ?? $message['subject']),
                'in_app' => null,
            };

            $row->fill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();

            return true;
        } catch (\Throwable $e) {
            report($e);
            $row->fill(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)])->save();

            return false;
        }
    }
}
