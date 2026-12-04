<?php

namespace App\Support;

use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use Illuminate\Support\Facades\DB;

/**
 * Double-entry ledger. Every entry balances per currency, is posted once per
 * idempotency key, and is never changed afterwards.
 */
class Ledger
{
    /** Account codes. */
    public static function clearing(string $cur): string { return "clearing:{$cur}"; }
    public static function fx(string $cur): string { return "fx:{$cur}"; }
    public static function commission(string $cur): string { return "revenue:commission:{$cur}"; }
    public static function adjustments(string $cur): string { return "adjustments:{$cur}"; }
    public static function vendor(int $vendorId, string $bucket, string $cur): string { return "vendor:{$vendorId}:{$bucket}:{$cur}"; }

    /**
     * @param  array<int, array{0: string, 1: string, 2: int, 3: int}>  $lines  [account code, currency, debit, credit]
     */
    public function post(string $key, string $type, string $description, array $lines, ?int $vendorId = null, $occurredAt = null): JournalEntry
    {
        if ($existing = JournalEntry::where('idempotency_key', $key)->first()) {
            return $existing;
        }

        $lines = array_values(array_filter($lines, fn ($l) => $l[2] !== 0 || $l[3] !== 0));

        foreach (collect($lines)->groupBy(1) as $currency => $group) {
            $debits = $group->sum(2);
            $credits = $group->sum(3);

            if ($debits !== $credits) {
                throw new \LogicException("Unbalanced {$type} entry in {$currency}: debits {$debits}, credits {$credits}.");
            }
        }

        return DB::transaction(function () use ($key, $type, $description, $lines, $vendorId, $occurredAt) {
            $entry = JournalEntry::create([
                'idempotency_key' => $key,
                'type' => $type,
                'description' => mb_substr($description, 0, 250),
                'vendor_id' => $vendorId,
                'occurred_at' => $occurredAt ?? now(),
            ]);

            foreach ($lines as [$code, $currency, $debit, $credit]) {
                if ($debit < 0 || $credit < 0) {
                    throw new \LogicException('Ledger lines cannot be negative; swap debit and credit instead.');
                }

                $entry->lines()->create([
                    'ledger_account_id' => $this->account($code, $currency)->id,
                    'debit_minor' => $debit,
                    'credit_minor' => $credit,
                    'currency' => $currency,
                ]);
            }

            return $entry;
        });
    }

    public function account(string $code, string $currency): LedgerAccount
    {
        $parts = explode(':', $code);

        return LedgerAccount::firstOrCreate(['code' => $code], [
            'currency' => $currency,
            'vendor_id' => $parts[0] === 'vendor' ? (int) $parts[1] : null,
            'type' => match ($parts[0]) {
                'clearing' => 'asset',
                'vendor' => 'liability',
                'revenue' => 'revenue',
                default => $parts[0],
            },
        ]);
    }

    /** What the account owes (credits − debits). For vendor and revenue accounts. */
    public function creditBalance(string $code): int
    {
        $account = LedgerAccount::where('code', $code)->first();

        if (! $account) {
            return 0;
        }

        return (int) $account->lines()->sum('credit_minor') - (int) $account->lines()->sum('debit_minor');
    }
}
