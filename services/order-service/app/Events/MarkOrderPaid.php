<?php

namespace App\Events;

use App\Models\Order;
use App\Support\OrderLifecycle;

/** payment.succeeded → order paid (checks amount and currency). */
class MarkOrderPaid
{
    public function __construct(private readonly OrderLifecycle $lifecycle) {}

    public function handle(array $data): void
    {
        if ($order = Order::find($data['order_id'])) {
            $this->lifecycle->markPaid($order, $data);
        }
    }
}
