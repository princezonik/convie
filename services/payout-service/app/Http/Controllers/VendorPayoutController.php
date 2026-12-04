<?php

namespace App\Http\Controllers;

use App\Models\JournalLine;
use App\Models\Payout;
use App\Models\Release;
use App\Models\VendorProjection;
use App\Support\Ledger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VendorPayoutController extends Controller
{
    public function balance(Request $request, Ledger $ledger): JsonResponse
    {
        $vendor = $this->vendor($request);
        $cur = $vendor->currency;
        $id = $vendor->vendor_id;

        return response()->json(['data' => [
            'currency' => $cur,
            'pending_minor' => $ledger->creditBalance(Ledger::vendor($id, 'pending', $cur)),
            'available_minor' => $ledger->creditBalance(Ledger::vendor($id, 'available', $cur)),
            'in_transit_minor' => $ledger->creditBalance(Ledger::vendor($id, 'in_transit', $cur)),
            'paid_out_minor' => (int) Payout::where('vendor_id', $id)->where('status', Payout::PAID)->sum('amount_minor'),
            'minimum_payout_minor' => config('payouts.minimum_minor')[$cur] ?? null,
            'next_release_at' => Release::where('vendor_id', $id)->whereNull('released_at')->whereNotNull('release_at')->min('release_at'),
            'awaiting_delivery_minor' => (int) Release::where('vendor_id', $id)->whereNull('released_at')->whereNull('release_at')->sum('amount_minor'),
            'on_hold' => ! $vendor->canBePaid(),
            'hold_reason' => $vendor->suspended ? 'Your account is suspended.' : ($vendor->held ? $vendor->hold_reason : null),
            'schedule' => 'Weekly, Mondays 09:00 WAT',
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(Payout::where('vendor_id', $this->vendor($request)->vendor_id)->latest('id')->paginate(25));
    }

    /** FR-23: a downloadable statement of every ledger line on the vendor's accounts. */
    public function statement(Request $request): StreamedResponse
    {
        $range = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        $vendor = $this->vendor($request);

        $lines = JournalLine::with('entry', 'account')
            ->whereHas('account', fn ($q) => $q->where('vendor_id', $vendor->vendor_id))
            ->whereHas('entry', fn ($q) => $q
                ->when($range['from'] ?? null, fn ($q, $d) => $q->where('occurred_at', '>=', $d))
                ->when($range['to'] ?? null, fn ($q, $d) => $q->where('occurred_at', '<', \Illuminate\Support\Carbon::parse($d)->addDay())))
            ->orderBy('id')->get();

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['date', 'type', 'description', 'balance', 'money_in', 'money_out', 'currency']);

            foreach ($lines as $line) {
                fputcsv($out, [
                    $line->entry->occurred_at->toDateTimeString(),
                    $line->entry->type,
                    $line->entry->description,
                    explode(':', $line->account->code)[2],
                    number_format($line->credit_minor / 100, 2, '.', ''),
                    number_format($line->debit_minor / 100, 2, '.', ''),
                    $line->currency,
                ]);
            }

            fclose($out);
        }, 'convie-statement-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function vendor(Request $request): VendorProjection
    {
        $vendor = VendorProjection::where('owner_user_id', $request->user()->id)->first();
        abort_unless($vendor, 403, 'Your vendor account is not approved yet.');

        return $vendor;
    }
}
