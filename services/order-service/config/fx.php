<?php

return [

    // static: the rates below. Replace with a live provider before taking cross-border payments.
    'provider' => env('FX_PROVIDER', 'static'),

    // Added when the buyer's currency differs from the vendor's (PRD: 1.5% default).
    'spread' => (float) env('FX_SPREAD', 0.015),

    // Units of each currency per 1 USD. PLACEHOLDER VALUES for development only.
    'per_usd' => [
        'USD' => 1.0,
        'NGN' => (float) env('FX_NGN_PER_USD', 1550),
        'GHS' => (float) env('FX_GHS_PER_USD', 15.5),
        'KES' => (float) env('FX_KES_PER_USD', 129),
        'GBP' => (float) env('FX_GBP_PER_USD', 0.79),
        'EUR' => (float) env('FX_EUR_PER_USD', 0.92),
    ],
];
