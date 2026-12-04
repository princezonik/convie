<?php

return [

    // redis (Redis Streams) or memory (tests, local runs without Redis)
    'transport' => env('EVENTS_TRANSPORT', 'redis'),

    'stream' => env('EVENTS_STREAM', 'convie:events'),
    'dead_stream' => env('EVENTS_DEAD_STREAM', 'convie:events:dead'),
    'max_length' => (int) env('EVENTS_MAX_LENGTH', 1000000),

    'redis' => [
        'host' => env('EVENTS_REDIS_HOST', env('REDIS_HOST', 'redis')),
        'port' => (int) env('EVENTS_REDIS_PORT', env('REDIS_PORT', 6379)),
        'password' => env('EVENTS_REDIS_PASSWORD', env('REDIS_PASSWORD')),
        'database' => (int) env('EVENTS_REDIS_DB', 0),
    ],

    // Event type => handler classes. A handler has handle(array $data, array $envelope): void
    // and runs inside a DB transaction together with the idempotency record.
    'handlers' => [
        'user.registered' => [App\Events\Notify::class],
        'vendor.applied' => [App\Events\Notify::class],
        'vendor.approved' => [App\Events\Notify::class],
        'vendor.rejected' => [App\Events\Notify::class],
        'vendor.suspended' => [App\Events\Notify::class],
        'vendor.reinstated' => [App\Events\Notify::class],
        'product.moderated' => [App\Events\Notify::class],
        'order.paid' => [App\Events\Notify::class],
        'order.cancelled' => [App\Events\Notify::class],
        'order.shipped' => [App\Events\Notify::class],
        'order.delivered' => [App\Events\Notify::class],
        'payment.refunded' => [App\Events\Notify::class],
        'payout.paid' => [App\Events\Notify::class],
        'payout.failed' => [App\Events\Notify::class],
    ],
];
