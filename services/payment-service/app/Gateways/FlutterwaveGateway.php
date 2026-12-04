<?php

namespace App\Gateways;

use App\Models\Payment;
use App\Models\Transfer;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Flutterwave v3 (KE primary, international cards). Its API takes major units,
 * so amounts are converted at the edge. Webhooks carry a verif-hash header that
 * must equal the secret hash set in the Flutterwave dashboard.
 */
class FlutterwaveGateway implements PaymentGateway
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'flutterwave';
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->config['base_url'])
            ->withToken((string) $this->config['secret_key'])
            ->timeout(config('payments.timeout'))
            ->acceptJson()
            ->throw();
    }

    private static function major(int $minor): float
    {
        return round($minor / 100, 2);
    }

    private static function minor(float|int|string $major): int
    {
        return (int) round(((float) $major) * 100);
    }

    public function initialize(Payment $payment): array
    {
        $link = $this->http()->post('/payments', [
            'tx_ref' => $payment->reference,
            'amount' => self::major($payment->amount_minor),
            'currency' => $payment->currency,
            'redirect_url' => $payment->callback_url,
            'customer' => ['email' => $payment->email],
            'meta' => ['order_id' => $payment->order_id, 'order_number' => $payment->order_number],
        ])->json('data.link');

        return ['authorization_url' => $link, 'gateway_reference' => null];
    }

    public function verify(Payment $payment): array
    {
        $data = $this->http()->get('/transactions/verify_by_reference', ['tx_ref' => $payment->reference])->json('data');

        return [
            'status' => match ($data['status'] ?? null) {
                'successful' => 'success',
                'failed', 'cancelled' => 'failed',
                default => 'pending',
            },
            'amount_minor' => isset($data['amount']) ? self::minor($data['amount']) : null,
            'currency' => $data['currency'] ?? null,
            'gateway_reference' => isset($data['id']) ? (string) $data['id'] : null,
            'paid_at' => $data['created_at'] ?? null,
            'reason' => $data['processor_response'] ?? null,
        ];
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): array
    {
        $id = $payment->gateway_reference ?: $this->verify($payment)['gateway_reference'];

        $data = $this->http()->post("/transactions/{$id}/refund", ['amount' => self::major($amountMinor), 'comments' => mb_substr($reason, 0, 200)])->json('data');

        return ['gateway_refund_id' => isset($data['id']) ? (string) $data['id'] : null];
    }

    public function transfer(Transfer $transfer, array $destination): array
    {
        $data = $this->http()->post('/transfers', [
            'account_bank' => $destination['method'] === 'mobile_money' ? strtoupper((string) $destination['provider']) : $destination['bank_code'],
            'account_number' => $destination['account_number'],
            'amount' => self::major($transfer->amount_minor),
            'currency' => $transfer->currency,
            'narration' => 'Convie payout '.$transfer->payout_id,
            'reference' => $transfer->reference,
            'beneficiary_name' => $destination['account_name'],
        ])->json('data');

        return ['status' => $this->transferStatus($data['status'] ?? null), 'gateway_transfer_id' => isset($data['id']) ? (string) $data['id'] : null, 'reason' => null];
    }

    public function verifyTransfer(Transfer $transfer): array
    {
        $data = $this->http()->get('/transfers/'.$transfer->gateway_transfer_id)->json('data');

        return ['status' => $this->transferStatus($data['status'] ?? null), 'reason' => $data['complete_message'] ?? null];
    }

    public function createSubaccount(array $destination, float $commissionPercent): ?string
    {
        if ($destination['method'] !== 'bank') {
            return null;
        }

        return $this->http()->post('/subaccounts', [
            'account_bank' => $destination['bank_code'],
            'account_number' => $destination['account_number'],
            'business_name' => $destination['business_name'],
            'business_email' => $destination['email'] ?? null,
            'country' => $destination['country'],
            'split_type' => 'percentage',
            'split_value' => $commissionPercent / 100,
        ])->json('data.subaccount_id');
    }

    public function parseWebhook(Request $request): ?array
    {
        $hash = (string) ($this->config['webhook_hash'] ?? '');

        if ($hash === '' || ! hash_equals($hash, (string) $request->header('verif-hash'))) {
            return null;
        }

        $event = (string) $request->input('event');
        $isTransfer = str_starts_with($event, 'transfer.');

        return [
            'key' => $event.':'.$request->input('data.id'),
            'kind' => $isTransfer ? 'transfer' : (str_starts_with($event, 'charge.') ? 'charge' : 'other'),
            'reference' => (string) ($isTransfer ? $request->input('data.reference') : $request->input('data.tx_ref')),
        ];
    }

    private function transferStatus(?string $status): string
    {
        return match (strtoupper((string) $status)) {
            'SUCCESSFUL' => 'success',
            'FAILED' => 'failed',
            default => 'pending',
        };
    }
}
