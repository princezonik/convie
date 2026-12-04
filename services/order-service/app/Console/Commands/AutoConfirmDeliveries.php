<?php

namespace App\Console\Commands;

use App\Models\SubOrder;
use App\Support\OrderLifecycle;
use Illuminate\Console\Command;

class AutoConfirmDeliveries extends Command
{
    protected $signature = 'orders:auto-confirm';

    protected $description = 'Confirm delivery of sub-orders shipped long enough ago (FR-14)';

    public function handle(OrderLifecycle $lifecycle): int
    {
        $count = 0;

        SubOrder::with('order')->where('status', SubOrder::SHIPPED)
            ->where('shipped_at', '<', now()->subDays(config('checkout.auto_confirm_days')))
            ->each(function (SubOrder $subOrder) use ($lifecycle, &$count) {
                $lifecycle->deliver($subOrder, auto: true);
                $count++;
            });

        $this->info("Auto-confirmed {$count} deliveries.");

        return self::SUCCESS;
    }
}
