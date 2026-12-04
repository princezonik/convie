<?php

namespace App\Events;

use App\Models\SubOrder;
use App\Support\OrderLifecycle;

/** payment.refunded → the sub-order is refunded. */
class RecordRefund
{
    public function __construct(private readonly OrderLifecycle $lifecycle) {}

    public function handle(array $data): void
    {
        if ($subOrder = SubOrder::find($data['sub_order_id'])) {
            $this->lifecycle->markRefunded($subOrder, (int) $data['amount_minor']);
        }
    }
}
