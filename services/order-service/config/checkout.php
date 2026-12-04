<?php

$eurozone = ['AT', 'BE', 'HR', 'CY', 'EE', 'FI', 'FR', 'DE', 'GR', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PT', 'SK', 'SI', 'ES'];

return [

    // Buyer's charged currency, from the shipping country.
    'country_currency' => array_merge(
        ['NG' => 'NGN', 'GH' => 'GHS', 'KE' => 'KES', 'GB' => 'GBP', 'US' => 'USD'],
        array_fill_keys($eurozone, 'EUR'),
    ),

    // Flat shipping per vendor sub-order, in the vendor's currency (minor units).
    'shipping_minor' => [
        'NGN' => (int) env('SHIPPING_NGN', 300000), // ₦3,000
        'GHS' => (int) env('SHIPPING_GHS', 3000),   // GH₵30
        'KES' => (int) env('SHIPPING_KES', 30000),  // KSh 300
    ],

    // Commission on the goods subtotal, per category; default otherwise.
    'commission' => [
        'default' => (float) env('COMMISSION_RATE', 0.08),
        'categories' => [
            // 'electronics' => 0.06,
        ],
    ],

    // How long an unpaid order holds its prices, rate and stock.
    'payment_window_minutes' => (int) env('PAYMENT_WINDOW_MINUTES', 30),

    // Shipped sub-orders are confirmed delivered automatically after this many days.
    'auto_confirm_days' => (int) env('AUTO_CONFIRM_DAYS', 14),
];
