<?php

return [

    // This service's name: used as its event consumer group and as the event producer.
    'service' => env('SERVICE_NAME', 'unknown'),

    // Internal gateway (nginx :8080) and the shared key every internal route requires.
    'internal_gateway_url' => env('INTERNAL_GATEWAY_URL', 'http://nginx:8080'),
    'internal_service_key' => env('INTERNAL_SERVICE_KEY'),
    'internal_timeout' => (int) env('INTERNAL_TIMEOUT', 3),

    // How long a validated token is trusted before asking auth-service again.
    'auth_cache_seconds' => (int) env('AUTH_CACHE_SECONDS', 60),

    // Public URL of the web frontend, for links in emails and payment callbacks.
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:8000'),
];
