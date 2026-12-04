<?php

namespace App\Events;

use App\Models\Order;
use App\Support\OrderLifecycle;

/** payment.failed → cancel and release stock. */
class CancelUnpaidOrder
{
    public function __construct(private readonly OrderLifecycle $lifecycle) {}

    public function handle(array $data): void
    {
        if ($order = Order::find($data['order_id'])) {
            $this->lifecycle->cancel($order, 'payment_failed');
        }
    }
}
