<?php

namespace App\Events;

use App\Models\ReviewEligibility;

/** order.delivered → the buyer can review each product in it. */
class RecordEligibility
{
    public function handle(array $data): void
    {
        foreach ($data['product_ids'] as $productId) {
            ReviewEligibility::firstOrCreate([
                'buyer_id' => $data['buyer_id'],
                'product_id' => $productId,
                'sub_order_id' => $data['sub_order_id'],
            ]);
        }
    }
}
