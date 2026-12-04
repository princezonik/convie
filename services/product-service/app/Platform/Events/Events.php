<?php

namespace App\Platform\Events;

use App\Platform\Http\RequestId;
use Illuminate\Support\Str;

/**
 * Publish an event through the outbox.
 *
 * Call inside the same DB transaction as the state change it describes:
 * the event is then sent if and only if the change commits.
 */
class Events
{
    public static function publish(string $type, array $data, int $version = 1): OutboxMessage
    {
        $envelope = [
            'id' => (string) Str::uuid(),
            'type' => $type,
            'version' => $version,
            'occurred_at' => now()->toIso8601ZuluString(),
            'producer' => (string) config('platform.service'),
            'request_id' => RequestId::current(),
            'data' => $data,
        ];

        return OutboxMessage::create([
            'event_id' => $envelope['id'],
            'type' => $type,
            'envelope' => $envelope,
        ]);
    }

    public static function envelope(string $type, array $data, ?string $producer = null): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => $type,
            'version' => 1,
            'occurred_at' => now()->toIso8601ZuluString(),
            'producer' => $producer ?? 'test',
            'request_id' => (string) Str::uuid(),
            'data' => $data,
        ];
    }
}
