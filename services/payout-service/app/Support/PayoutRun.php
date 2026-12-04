<?php

namespace App\Support;

use App\Models\Payout;
use App\Models\VendorProjection;
use App\Platform\Events\Events;
use App\Platform\Http\Internal;
use Illuminate\Support\Facades\DB;

class PayoutRun
{
    public function __construct(private readonly Ledger $ledger, private readonly Postings $postings) {}

    /** @return Payout[] payouts started */
    public function run(): array
    {
        $started = [];

        foreach (VendorProjection::where('suspended', false)->where('held', false)->get() as $vendor) {
            if ($payout = $this->payVendor($vendor)) {
                $started[] = $payout;
            }
        }

        return $started;
    }

    public function payVendor(VendorProjection $vendor): ?Payout
    {
        $currency = $vendor->currency;
        $available = $this->ledger->creditBalance(Ledger::vendor($vendor->vendor_id, 'available', $currency));
        $minimum = config('payouts.minimum_minor')[$currency] ?? PHP_INT_MAX;

        if (! $vendor->canBePaid() || $available < $minimum) {
            return null;
        }

        $payout = DB::transaction(function () use ($vendor, $available, $currency) {
            $payout = Payout::create(['vendor_id' => $vendor->vendor_id, 'amount_minor' => $available, 'currency' => $currency, 'status' => Payout::IN_TRANSIT]);
            $this->postings->payoutSent($payout);

            return $payout;
        });

        try {
            $transfer = Internal::call('payment', fn ($http) => $http->post('/api/internal/transfers', [
                'payout_id' => $payout->id,
                'vendor_id' => $vendor->vendor_id,
                'amount_minor' => $payout->amount_minor,
                'currency' => $currency,
            ]))->json('data');

            $payout->update(['transfer_reference' => $transfer['reference'] ?? null]);
        } catch (\Throwable $e) {
            report($e);
            $this->fail($payout, 'Could not start the transfer: '.$e->getMessage());
        }

        return $payout->refresh();
    }

    public function settle(Payout $payout): void
    {
        DB::transaction(function () use ($payout) {
            $payout = Payout::whereKey($payout->id)->lockForUpdate()->first();

            if ($payout->status !== Payout::IN_TRANSIT) {
                return;
            }

            $this->postings->payoutSettled($payout);
            $payout->update(['status' => Payout::PAID, 'paid_at' => now()]);

            Events::publish('payout.paid', [
                'payout_id' => $payout->id,
                'vendor_id' => $payout->vendor_id,
                'amount_minor' => $payout->amount_minor,
                'currency' => $payout->currency,
                'reference' => $payout->transfer_reference,
                'reason' => null,
            ]);
        });
    }

    public function fail(Payout $payout, ?string $reason): void
    {
        DB::transaction(function () use ($payout, $reason) {
            $payout = Payout::whereKey($payout->id)->lockForUpdate()->first();

            if ($payout->status !== Payout::IN_TRANSIT) {
                return;
            }

            $this->postings->payoutReturned($payout);
            $payout->update(['status' => Payout::FAILED, 'failure_reason' => mb_substr((string) $reason, 0, 250)]);

            Events::publish('payout.failed', [
                'payout_id' => $payout->id,
                'vendor_id' => $payout->vendor_id,
                'amount_minor' => $payout->amount_minor,
                'currency' => $payout->currency,
                'reference' => $payout->transfer_reference,
                'reason' => $payout->failure_reason,
            ]);
        });
    }
}
