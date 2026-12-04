<?php

return [
    // Who receives operations alerts (new vendor applications, failed payouts).
    'ops_email' => env('OPS_EMAIL', 'ops@convie.local'),

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'), // log or termii
        'termii' => [
            'base_url' => env('TERMII_BASE_URL', 'https://api.ng.termii.com'),
            'api_key' => env('TERMII_API_KEY'),
            'sender_id' => env('TERMII_SENDER_ID', 'Convie'),
        ],
    ],
];
