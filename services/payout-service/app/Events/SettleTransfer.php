<?php

namespace App\Events;

use App\Models\Payout;
use App\Support\PayoutRun;

/** transfer.succeeded / transfer.failed → close the payout. */
class SettleTransfer
{
    public function __construct(private readonly PayoutRun $payouts) {}

    public function handle(array $data, array $envelope): void
    {
        $payout = Payout::find($data['payout_id']);

        if (! $payout) {
            return;
        }

        $envelope['type'] === 'transfer.succeeded'
            ? $this->payouts->settle($payout)
            : $this->payouts->fail($payout, $data['reason'] ?? 'Transfer failed');
    }
}
