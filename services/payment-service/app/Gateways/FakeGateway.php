<?php

namespace App\Gateways;

use App\Models\Payment;
use App\Models\Transfer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * For development and tests. Payments are approved or declined on a page this
 * service serves at /api/payments/fake/{reference}.
 */
class FakeGateway implements PaymentGateway
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'fake';
    }

    public function initialize(Payment $payment): array
    {
        return [
            'authorization_url' => rtrim($this->config['public_url'], '/').'/api/payments/fake/'.$payment->reference,
            'gateway_reference' => 'fake_'.Str::lower(Str::random(10)),
        ];
    }

    public function verify(Payment $payment): array
    {
        return [
            'status' => match ($payment->fake_outcome) {
                'success' => 'success',
                'failed' => 'failed',
                default => 'pending',
            },
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'gateway_reference' => $payment->gateway_reference,
            'paid_at' => now()->toIso8601ZuluString(),
            'reason' => $payment->fake_outcome === 'failed' ? 'Declined on the test payment page' : null,
        ];
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): array
    {
        return ['gateway_refund_id' => 'fake_rf_'.Str::lower(Str::random(8))];
    }

    public function transfer(Transfer $transfer, array $destination): array
    {
        $outcome = $this->config['transfer_outcome'] ?? 'success';

        return [
            'status' => $outcome === 'failed' ? 'failed' : 'success',
            'gateway_transfer_id' => 'fake_tr_'.Str::lower(Str::random(8)),
            'reason' => $outcome === 'failed' ? 'Simulated transfer failure' : null,
        ];
    }

    public function verifyTransfer(Transfer $transfer): array
    {
        return ['status' => 'success', 'reason' => null];
    }

    public function createSubaccount(array $destination, float $commissionPercent): ?string
    {
        return 'FAKE_SUB_'.$destination['vendor_id'];
    }

    public function parseWebhook(Request $request): ?array
    {
        return null; // the fake gateway reports through its page, not webhooks
    }
}
