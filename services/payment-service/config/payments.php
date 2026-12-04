<?php

return [

    // Buyer country → gateways to try, in order (PRD routing table; decision D8: no Stripe yet).
    'routing' => [
        'NG' => ['paystack', 'flutterwave'],
        'GH' => ['paystack', 'flutterwave'],
        'KE' => ['flutterwave', 'paystack'],
        'default' => ['flutterwave'],
    ],

    // Set to "fake" in development to send every payment, refund and transfer to the fake gateway.
    'override' => env('PAYMENT_GATEWAY_OVERRIDE'),

    'gateways' => [
        'paystack' => [
            'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
            'secret_key' => env('PAYSTACK_SECRET_KEY'),
        ],
        'flutterwave' => [
            'base_url' => env('FLUTTERWAVE_BASE_URL', 'https://api.flutterwave.com/v3'),
            'secret_key' => env('FLUTTERWAVE_SECRET_KEY'),
            'webhook_hash' => env('FLUTTERWAVE_WEBHOOK_HASH'),
        ],
        'fake' => [
            // Public URL that reaches this service's /api/payments/fake page through nginx.
            'public_url' => env('PUBLIC_API_URL', 'http://localhost:8000'),
            'transfer_outcome' => env('FAKE_TRANSFER_OUTCOME', 'success'),
        ],
    ],

    'timeout' => (int) env('GATEWAY_TIMEOUT', 15),

    // Commission percentage given to gateways when creating vendor subaccounts.
    'subaccount_commission_percent' => (float) env('SUBACCOUNT_COMMISSION_PERCENT', 8),

    'reconcile' => [
        'payment_after_minutes' => 2,
        'transfer_after_minutes' => 10,
    ],
];
