<?php

namespace App\Support;

use App\Gateways\GatewayManager;
use App\Models\Transfer;
use App\Platform\Events\Events;
use App\Platform\Http\Internal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Vendor payouts sent through the gateway's transfer API. */
class Transfers
{
    public function __construct(private readonly GatewayManager $gateways) {}

    public function send(array $data): Transfer
    {
        if ($existing = Transfer::where('payout_id', $data['payout_id'])->first()) {
            return $existing; // payout-service retried
        }

        $destination = Internal::call('vendor', fn ($http) => $http->get("/api/internal/vendors/{$data['vendor_id']}/payout-destination"))->json('data');
        abort_unless($destination['currency'] === $data['currency'], 422, 'The payout currency does not match the vendor\'s settlement currency.');

        $gateway = $this->gateways->routeFor($destination['country'])[0] ?? null;
        abort_unless($gateway, 503, 'No payment gateway is configured for transfers.');

        $transfer = Transfer::create([
            'reference' => 'trf_'.Str::lower(Str::random(24)),
            'payout_id' => $data['payout_id'],
            'vendor_id' => $data['vendor_id'],
            'amount_minor' => $data['amount_minor'],
            'currency' => $data['currency'],
            'gateway' => $gateway,
            'status' => Transfer::PENDING,
        ]);

        try {
            $result = $this->gateways->get($gateway)->transfer($transfer, $destination);
        } catch (\Throwable $e) {
            report($e);
            $result = ['status' => 'failed', 'gateway_transfer_id' => null, 'reason' => 'Gateway rejected the transfer'];
        }

        $transfer->update(['gateway_transfer_id' => $result['gateway_transfer_id']]);
        $this->settle($transfer, $result['status'], $result['reason']);

        return $transfer->refresh();
    }

    /** Ask the gateway how a pending transfer ended. */
    public function confirm(Transfer $transfer): void
    {
        if ($transfer->status !== Transfer::PENDING) {
            return;
        }

        $result = $this->gateways->get($transfer->gateway)->verifyTransfer($transfer);
        $this->settle($transfer, $result['status'], $result['reason']);
    }

    private function settle(Transfer $transfer, string $status, ?string $reason): void
    {
        if ($status === 'pending') {
            return;
        }

        DB::transaction(function () use ($transfer, $status, $reason) {
            $transfer = Transfer::whereKey($transfer->id)->lockForUpdate()->first();

            if ($transfer->status !== Transfer::PENDING) {
                return;
            }

            $succeeded = $status === 'success';
            $transfer->update(['status' => $succeeded ? Transfer::SUCCEEDED : Transfer::FAILED, 'failure_reason' => $succeeded ? null : $reason]);

            Events::publish($succeeded ? 'transfer.succeeded' : 'transfer.failed', [
                'reference' => $transfer->reference,
                'payout_id' => $transfer->payout_id,
                'vendor_id' => $transfer->vendor_id,
                'gateway' => $transfer->gateway,
                'reason' => $transfer->failure_reason,
            ]);
        });
    }
}
