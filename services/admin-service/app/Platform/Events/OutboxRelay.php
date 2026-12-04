<?php

namespace App\Platform\Events;

/**
 * Sends unpublished outbox rows to the transport, oldest first.
 */
class OutboxRelay
{
    public function __construct(private readonly Transport $transport) {}

    public function relay(int $limit = 100): int
    {
        $sent = 0;

        $messages = OutboxMessage::whereNull('published_at')->orderBy('id')->limit($limit)->get();

        foreach ($messages as $message) {
            try {
                $this->transport->publish($message->envelope);
            } catch (\Throwable $e) {
                $message->increment('attempts');
                $message->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
                report($e);

                break; // keep order: stop at the first failure and retry next loop
            }

            $message->forceFill(['published_at' => now(), 'last_error' => null])->save();
            $sent++;
        }

        return $sent;
    }
}
