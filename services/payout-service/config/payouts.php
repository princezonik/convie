<?php

return [
    // Funds become available this many days after delivery (PRD: 7, or 14 for new vendors).
    'hold_days' => (int) env('HOLD_DAYS', 7),
    'new_vendor_hold_days' => (int) env('NEW_VENDOR_HOLD_DAYS', 14),
    'new_vendor_period_days' => (int) env('NEW_VENDOR_PERIOD_DAYS', 60),

    // Smallest payout per currency, in minor units.
    'minimum_minor' => [
        'NGN' => (int) env('PAYOUT_MIN_NGN', 500000), // ₦5,000
        'GHS' => (int) env('PAYOUT_MIN_GHS', 5000),   // GH₵50
        'KES' => (int) env('PAYOUT_MIN_KES', 50000),  // KSh 500
    ],
];
