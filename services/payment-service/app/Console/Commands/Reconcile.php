<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Models\Transfer;
use App\Support\Payments;
use App\Support\Transfers;
use Illuminate\Console\Command;

/** PRD risk: a lost webhook. Re-check anything left pending with the gateway. */
class Reconcile extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Re-verify pending payments and transfers with their gateways';

    public function handle(Payments $payments, Transfers $transfers): int
    {
        $p = Payment::where('status', Payment::PENDING)->whereNotNull('gateway')
            ->where('created_at', '<', now()->subMinutes(config('payments.reconcile.payment_after_minutes')))
            ->where('created_at', '>', now()->subDay())
            ->get();

        foreach ($p as $payment) {
            rescue(fn () => $payments->confirm($payment));
        }

        $t = Transfer::where('status', Transfer::PENDING)
            ->where('created_at', '<', now()->subMinutes(config('payments.reconcile.transfer_after_minutes')))
            ->get();

        foreach ($t as $transfer) {
            rescue(fn () => $transfers->confirm($transfer));
        }

        $this->info("Checked {$p->count()} payments and {$t->count()} transfers.");

        return self::SUCCESS;
    }
}
