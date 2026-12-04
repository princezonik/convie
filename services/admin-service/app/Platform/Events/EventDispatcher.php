<?php

namespace App\Platform\Events;

use Illuminate\Support\Facades\DB;

/**
 * Runs this service's handlers for one event, exactly once per event id.
 */
class EventDispatcher
{
    public const HANDLED = 'handled';
    public const DUPLICATE = 'duplicate';
    public const IGNORED = 'ignored';

    public function dispatch(array $envelope): string
    {
        $handlers = config('events.handlers', [])[$envelope['type'] ?? ''] ?? [];

        if (! $handlers || empty($envelope['id'])) {
            return self::IGNORED;
        }

        return DB::transaction(function () use ($envelope, $handlers) {
            if (ProcessedEvent::whereKey($envelope['id'])->lockForUpdate()->exists()) {
                return self::DUPLICATE;
            }

            foreach ((array) $handlers as $handler) {
                app($handler)->handle($envelope['data'] ?? [], $envelope);
            }

            ProcessedEvent::create([
                'id' => $envelope['id'],
                'type' => $envelope['type'],
                'producer' => $envelope['producer'] ?? null,
            ]);

            return self::HANDLED;
        });
    }
}
