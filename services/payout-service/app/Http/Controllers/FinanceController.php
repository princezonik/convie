<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Support\PayoutRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    /** Every account's debits, credits and balance. Per currency, debits must equal credits. */
    public function trialBalance(): JsonResponse
    {
        $accounts = LedgerAccount::withSum('lines as debits', 'debit_minor')->withSum('lines as credits', 'credit_minor')
            ->orderBy('currency')->orderBy('code')->get()
            ->map(fn ($a) => [
                'code' => $a->code,
                'type' => $a->type,
                'currency' => $a->currency,
                'debit_minor' => (int) $a->debits,
                'credit_minor' => (int) $a->credits,
                'balance_minor' => (int) $a->debits - (int) $a->credits,
            ]);

        $totals = $accounts->groupBy('currency')->map(fn ($g) => [
            'debit_minor' => $g->sum('debit_minor'),
            'credit_minor' => $g->sum('credit_minor'),
            'balanced' => $g->sum('debit_minor') === $g->sum('credit_minor'),
        ]);

        return response()->json(['data' => ['accounts' => $accounts->values(), 'totals' => $totals]]);
    }

    public function journal(Request $request): JsonResponse
    {
        $filters = $request->validate(['type' => ['nullable', 'string'], 'vendor_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        $entries = JournalEntry::with('lines.account')
            ->when($filters['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when($filters['vendor_id'] ?? null, fn ($q, $v) => $q->where('vendor_id', $v))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('occurred_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('occurred_at', '<=', $d))
            ->latest('id')->paginate(50);

        return response()->json($entries);
    }

    public function runPayouts(PayoutRun $run): JsonResponse
    {
        $payouts = $run->run();

        return response()->json(['message' => 'Started '.count($payouts).' payouts.', 'data' => $payouts]);
    }
}
