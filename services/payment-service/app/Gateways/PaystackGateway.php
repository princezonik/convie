<?php

namespace App\Gateways;

use App\Models\Payment;
use App\Models\Transfer;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Paystack (NG, GH primary). Amounts are already in minor units (kobo, pesewas).
 * Webhooks are signed with HMAC-SHA512 of the raw body using the secret key.
 */
class PaystackGateway implements PaymentGateway
{
    public function __construct(private readonly array $config) {}

    public function name(): string
    {
        return 'paystack';
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->config['base_url'])
            ->withToken((string) $this->config['secret_key'])
            ->timeout(config('payments.timeout'))
            ->acceptJson()
            ->throw();
    }

    public function initialize(Payment $payment): array
    {
        $data = $this->http()->post('/transaction/initialize', [
            'email' => $payment->email,
            'amount' => $payment->amount_minor,
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'callback_url' => $payment->callback_url,
            'metadata' => ['order_id' => $payment->order_id, 'order_number' => $payment->order_number],
        ])->json('data');

        return ['authorization_url' => $data['authorization_url'], 'gateway_reference' => $data['reference'] ?? $payment->reference];
    }

    public function verify(Payment $payment): array
    {
        $data = $this->http()->get('/transaction/verify/'.rawurlencode($payment->reference))->json('data');

        return [
            'status' => match ($data['status'] ?? null) {
                'success' => 'success',
                'failed', 'abandoned', 'reversed' => 'failed',
                default => 'pending',
            },
            'amount_minor' => isset($data['amount']) ? (int) $data['amount'] : null,
            'currency' => $data['currency'] ?? null,
            'gateway_reference' => isset($data['id']) ? (string) $data['id'] : null,
            'paid_at' => $data['paid_at'] ?? null,
            'reason' => $data['gateway_response'] ?? null,
        ];
    }

    public function refund(Payment $payment, int $amountMinor, string $reason): array
    {
        $data = $this->http()->post('/refund', [
            'transaction' => $payment->reference,
            'amount' => $amountMinor,
            'merchant_note' => mb_substr($reason, 0, 200),
        ])->json('data');

        return ['gateway_refund_id' => isset($data['id']) ? (string) $data['id'] : null];
    }

    public function transfer(Transfer $transfer, array $destination): array
    {
        $recipient = $this->http()->post('/transferrecipient', [
            'type' => match (true) {
                $destination['method'] === 'mobile_money' => 'mobile_money',
                $destination['country'] === 'GH' => 'ghipss',
                $destination['country'] === 'KE' => 'kepss',
                default => 'nuban',
            },
            'name' => $destination['account_name'],
            'account_number' => $destination['account_number'],
            'bank_code' => $destination['bank_code'] ?? $destination['provider'],
            'currency' => $transfer->currency,
        ])->json('data.recipient_code');

        $data = $this->http()->post('/transfer', [
            'source' => 'balance',
            'amount' => $transfer->amount_minor,
            'recipient' => $recipient,
            'reference' => $transfer->reference,
            'reason' => 'Convie payout '.$transfer->payout_id,
        ])->json('data');

        return ['status' => $this->transferStatus($data['status'] ?? null), 'gateway_transfer_id' => $data['transfer_code'] ?? null, 'reason' => null];
    }

    public function verifyTransfer(Transfer $transfer): array
    {
        $data = $this->http()->get('/transfer/verify/'.rawurlencode($transfer->reference))->json('data');

        return ['status' => $this->transferStatus($data['status'] ?? null), 'reason' => $data['reason'] ?? null];
    }

    public function createSubaccount(array $destination, float $commissionPercent): ?string
    {
        if ($destination['method'] !== 'bank') {
            return null;
        }

        return $this->http()->post('/subaccount', [
            'business_name' => $destination['business_name'],
            'settlement_bank' => $destination['bank_code'],
            'account_number' => $destination['account_number'],
            'percentage_charge' => $commissionPercent,
        ])->json('data.subaccount_code');
    }

    public function parseWebhook(Request $request): ?array
    {
        $expected = hash_hmac('sha512', $request->getContent(), (string) $this->config['secret_key']);

        if (! $this->config['secret_key'] || ! hash_equals($expected, (string) $request->header('x-paystack-signature'))) {
            return null;
        }

        $event = (string) $request->input('event');

        return [
            'key' => $event.':'.$request->input('data.id', $request->input('data.reference')),
            'kind' => str_starts_with($event, 'transfer.') ? 'transfer' : (str_starts_with($event, 'charge.') ? 'charge' : 'other'),
            'reference' => (string) $request->input('data.reference'),
        ];
    }

    private function transferStatus(?string $status): string
    {
        return match ($status) {
            'success' => 'success',
            'failed', 'reversed', 'abandoned', 'rejected' => 'failed',
            default => 'pending',
        };
    }
}
