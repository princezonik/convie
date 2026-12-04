<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Support\OrderLifecycle;
use Illuminate\Console\Command;

class ExpireOrders extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Cancel unpaid orders whose payment window has passed';

    public function handle(OrderLifecycle $lifecycle): int
    {
        $count = 0;

        Order::where('status', Order::PENDING_PAYMENT)->where('expires_at', '<', now())
            ->each(function (Order $order) use ($lifecycle, &$count) {
                $count += (int) $lifecycle->cancel($order, 'expired');
            });

        $this->info("Expired {$count} orders.");

        return self::SUCCESS;
    }
}
