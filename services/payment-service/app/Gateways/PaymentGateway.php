<?php

namespace App\Gateways;

use App\Models\Payment;
use App\Models\Transfer;
use Illuminate\Http\Request;

/**
 * One interface for every payment provider. No other service talks to a gateway.
 *
 * Status values returned by verify/verifyTransfer: 'success', 'failed' or 'pending'.
 */
interface PaymentGateway
{
    public function name(): string;

    /** @return array{authorization_url: string, gateway_reference: ?string} */
    public function initialize(Payment $payment): array;

    /** @return array{status: string, amount_minor: ?int, currency: ?string, gateway_reference: ?string, paid_at: ?string, reason: ?string} */
    public function verify(Payment $payment): array;

    /** @return array{gateway_refund_id: ?string} */
    public function refund(Payment $payment, int $amountMinor, string $reason): array;

    /** @return array{status: string, gateway_transfer_id: ?string, reason: ?string} */
    public function transfer(Transfer $transfer, array $destination): array;

    /** @return array{status: string, reason: ?string} */
    public function verifyTransfer(Transfer $transfer): array;

    public function createSubaccount(array $destination, float $commissionPercent): ?string;

    /**
     * Check the signature and say what the webhook is about.
     *
     * @return array{key: string, kind: string, reference: string}|null null when the signature is wrong
     */
    public function parseWebhook(Request $request): ?array;
}
