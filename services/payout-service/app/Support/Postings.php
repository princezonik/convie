<?php

namespace App\Support;

use App\Models\Payout;
use App\Models\Release;
use App\Models\VendorProjection;
use Illuminate\Support\Carbon;

/**
 * The ledger postings for each business event. The table in
 * docs/specs/services/payout.md describes exactly these.
 */
class Postings
{
    public function __construct(private readonly Ledger $ledger) {}

    public function orderPaid(array $order, array $sub): void
    {
        $c = $order['currency'];
        $v = $sub['vendor_currency'];
        $vendor = $sub['vendor_id'];
        $gross = $sub['subtotal_minor'] + $sub['shipping_minor'];

        $lines = $c === $v
            ? [
                [Ledger::clearing($c), $c, $sub['charged_total_minor'], 0],
                [Ledger::vendor($vendor, 'pending', $v), $v, 0, $sub['vendor_net_minor']],
                [Ledger::commission($v), $v, 0, $sub['commission_minor']],
                // Same currency means charged total equals gross; anything else is a rounding adjustment.
                ...$this->adjust($c, $sub['charged_total_minor'] - $gross),
            ]
            : [
                [Ledger::clearing($c), $c, $sub['charged_total_minor'], 0],
                [Ledger::fx($c), $c, 0, $sub['charged_total_minor']],
                [Ledger::fx($v), $v, $gross, 0],
                [Ledger::vendor($vendor, 'pending', $v), $v, 0, $sub['vendor_net_minor']],
                [Ledger::commission($v), $v, 0, $sub['commission_minor']],
            ];

        $this->ledger->post("order.paid:{$sub['sub_order_id']}", 'capture',
            "Order {$order['number']} sub-order {$sub['sub_order_id']}", $lines, $vendor, Carbon::parse($order['paid_at'] ?? now()));

        Release::firstOrCreate(['sub_order_id' => $sub['sub_order_id']], [
            'vendor_id' => $vendor,
            'amount_minor' => $sub['vendor_net_minor'],
            'currency' => $v,
        ]);
    }

    public function scheduleRelease(array $data): void
    {
        $release = Release::where('sub_order_id', $data['sub_order_id'])->first();

        if (! $release || $release->released_at) {
            return;
        }

        $vendor = VendorProjection::find($release->vendor_id);
        $days = $vendor?->isNew() ? config('payouts.new_vendor_hold_days') : config('payouts.hold_days');

        $release->update(['release_at' => Carbon::parse($data['delivered_at'])->addDays($days)]);
    }

    public function release(Release $release): void
    {
        if ($release->amount_minor > 0) {
            $this->ledger->post("release:{$release->sub_order_id}", 'release', "Hold over for sub-order {$release->sub_order_id}", [
                [Ledger::vendor($release->vendor_id, 'pending', $release->currency), $release->currency, $release->amount_minor, 0],
                [Ledger::vendor($release->vendor_id, 'available', $release->currency), $release->currency, 0, $release->amount_minor],
            ], $release->vendor_id);
        }

        $release->update(['released_at' => now()]);
    }

    public function refund(array $r): void
    {
        $c = $r['currency'];
        $v = $r['vendor_currency'];
        $vendor = $r['vendor_id'];
        $release = Release::where('sub_order_id', $r['sub_order_id'])->first();
        $bucket = $release && ! $release->released_at ? 'pending' : 'available';
        $vendorSide = $r['vendor_amount_minor'] + $r['commission_reversed_minor'];

        $lines = $c === $v
            ? [
                [Ledger::vendor($vendor, $bucket, $v), $v, $r['vendor_amount_minor'], 0],
                [Ledger::commission($v), $v, $r['commission_reversed_minor'], 0],
                [Ledger::clearing($c), $c, 0, $r['amount_minor']],
                ...$this->adjust($c, $vendorSide - $r['amount_minor']),
            ]
            : [
                [Ledger::vendor($vendor, $bucket, $v), $v, $r['vendor_amount_minor'], 0],
                [Ledger::commission($v), $v, $r['commission_reversed_minor'], 0],
                [Ledger::fx($v), $v, 0, $vendorSide],
                [Ledger::fx($c), $c, $r['amount_minor'], 0],
                [Ledger::clearing($c), $c, 0, $r['amount_minor']],
            ];

        $this->ledger->post("refund:{$r['refund_id']}", 'refund', "Refund {$r['refund_id']} on sub-order {$r['sub_order_id']}: {$r['reason']}", $lines, $vendor);

        if ($release && ! $release->released_at) {
            $release->update(['amount_minor' => max(0, $release->amount_minor - $r['vendor_amount_minor'])]);
        }
    }

    public function payoutSent(Payout $payout): void
    {
        $this->ledger->post("payout:{$payout->id}:sent", 'payout', "Payout {$payout->id} sent", [
            [Ledger::vendor($payout->vendor_id, 'available', $payout->currency), $payout->currency, $payout->amount_minor, 0],
            [Ledger::vendor($payout->vendor_id, 'in_transit', $payout->currency), $payout->currency, 0, $payout->amount_minor],
        ], $payout->vendor_id);
    }

    public function payoutSettled(Payout $payout): void
    {
        $this->ledger->post("payout:{$payout->id}:settled", 'payout', "Payout {$payout->id} received by vendor", [
            [Ledger::vendor($payout->vendor_id, 'in_transit', $payout->currency), $payout->currency, $payout->amount_minor, 0],
            [Ledger::clearing($payout->currency), $payout->currency, 0, $payout->amount_minor],
        ], $payout->vendor_id);
    }

    public function payoutReturned(Payout $payout): void
    {
        $this->ledger->post("payout:{$payout->id}:returned", 'payout_reversal', "Payout {$payout->id} failed; returned to available", [
            [Ledger::vendor($payout->vendor_id, 'in_transit', $payout->currency), $payout->currency, $payout->amount_minor, 0],
            [Ledger::vendor($payout->vendor_id, 'available', $payout->currency), $payout->currency, 0, $payout->amount_minor],
        ], $payout->vendor_id);
    }

    /** A balancing line for rounding differences, so they are visible rather than hidden. */
    private function adjust(string $currency, int $difference): array
    {
        if ($difference === 0) {
            return [];
        }

        return [[Ledger::adjustments($currency), $currency, $difference < 0 ? -$difference : 0, $difference > 0 ? $difference : 0]];
    }
}
