<?php

return [
    'categories' => [
        'fashion' => 'Fashion',
        'beauty' => 'Beauty and personal care',
        'home' => 'Home and living',
        'food' => 'Food and groceries',
        'crafts' => 'Arts and crafts',
        'electronics' => 'Electronics',
        'books' => 'Books and stationery',
        'kids' => 'Kids and baby',
        'other' => 'Other',
    ],

    // FR-09: a vendor's listings need admin approval until this many have been approved.
    'review_until_approved' => (int) env('LISTINGS_REVIEW_UNTIL', 10),
];
