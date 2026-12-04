<?php

namespace App\Support;

use App\Gateways\GatewayManager;
use App\Models\Payment;
use App\Models\Refund;
use App\Platform\Events\Events;
use App\Platform\Http\ServiceUnavailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class Payments
{
    public function __construct(private readonly GatewayManager $gateways) {}

    /** Start a payment, trying the country's gateways in order (BR-11). */
    public function initialize(array $data): Payment
    {
        $existing = Payment::where('order_id', $data['order_id'])->where('status', Payment::PENDING)->first();
        if ($existing) {
            return $existing; // order-service retried: same payment
        }

        $payment = Payment::create($data + ['reference' => 'pay_'.Str::lower(Str::random(24)), 'status' => Payment::PENDING]);
        $route = $this->gateways->routeFor($payment->country);

        foreach ($route as $name) {
            try {
                $result = $this->gateways->get($name)->initialize($payment);
                $payment->update(['gateway' => $name, 'authorization_url' => $result['authorization_url'], 'gateway_reference' => $result['gateway_reference']]);

                return $payment;
            } catch (\Throwable $e) {
                report($e);
                logger()->warning("Gateway {$name} failed to initialise; trying the next one.", ['reference' => $payment->reference]);
            }
        }

        $payment->update(['status' => Payment::FAILED, 'failure_reason' => 'No gateway could start the payment']);

        throw new ServiceUnavailable('payment gateway', 0, $route ? 'Tried: '.implode(', ', $route) : 'No gateway configured');
    }

    /**
     * FR-16: never trust a webhook or redirect. Ask the gateway, and mark paid only
     * if it says success for exactly the amount and currency we asked for.
     */
    public function confirm(Payment $payment): Payment
    {
        if ($payment->status !== Payment::PENDING || ! $payment->gateway) {
            return $payment;
        }

        $result = $this->gateways->get($payment->gateway)->verify($payment);

        if ($result['status'] === 'pending') {
            return $payment;
        }

        return DB::transaction(function () use ($payment, $result) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($payment->status !== Payment::PENDING) {
                return $payment;
            }

            $matches = $result['amount_minor'] === $payment->amount_minor && strtoupper((string) $result['currency']) === $payment->currency;

            if ($result['status'] === 'success' && $matches) {
                $payment->update([
                    'status' => Payment::SUCCEEDED,
                    'paid_at' => now(),
                    'gateway_reference' => $result['gateway_reference'] ?? $payment->gateway_reference,
                ]);

                Events::publish('payment.succeeded', [
                    'reference' => $payment->reference,
                    'order_id' => $payment->order_id,
                    'amount_minor' => $payment->amount_minor,
                    'currency' => $payment->currency,
                    'gateway' => $payment->gateway,
                    'paid_at' => $payment->paid_at->toIso8601ZuluString(),
                ]);

                return $payment;
            }

            $reason = $result['status'] === 'success'
                ? "Amount mismatch: gateway reported {$result['amount_minor']} {$result['currency']}"
                : ($result['reason'] ?: 'Payment failed');

            if ($result['status'] === 'success') {
                logger()->error('Gateway amount does not match the payment.', ['reference' => $payment->reference]);
            }

            $payment->update(['status' => Payment::FAILED, 'failure_reason' => mb_substr($reason, 0, 250)]);
            Events::publish('payment.failed', ['reference' => $payment->reference, 'order_id' => $payment->order_id, 'reason' => $payment->failure_reason]);

            return $payment;
        });
    }

    public function refund(Payment $payment, array $data): Refund
    {
        if ($existing = $payment->refunds()->where('sub_order_id', $data['sub_order_id'])->first()) {
            return $existing;
        }

        if ($payment->status !== Payment::SUCCEEDED) {
            throw new HttpException(409, 'Only a successful payment can be refunded.');
        }

        if ($data['amount_minor'] > $payment->amount_minor - $payment->refunded_minor) {
            throw new HttpException(422, 'The refund is more than what is left to refund on this payment.');
        }

        $result = $this->gateways->get($payment->gateway)->refund($payment, $data['amount_minor'], $data['reason']);

        return DB::transaction(function () use ($payment, $data, $result) {
            $refund = $payment->refunds()->create([
                'sub_order_id' => $data['sub_order_id'],
                'vendor_id' => $data['vendor_id'],
                'amount_minor' => $data['amount_minor'],
                'vendor_currency' => $data['vendor_currency'],
                'vendor_amount_minor' => $data['vendor_amount_minor'],
                'commission_reversed_minor' => $data['commission_reversed_minor'],
                'status' => 'processed',
                'gateway_refund_id' => $result['gateway_refund_id'],
                'reason' => $data['reason'],
            ]);

            $payment->increment('refunded_minor', $data['amount_minor']);

            Events::publish('payment.refunded', [
                'refund_id' => $refund->id,
                'reference' => $payment->reference,
                'order_id' => $payment->order_id,
                'order_number' => $payment->order_number,
                'sub_order_id' => $refund->sub_order_id,
                'buyer_id' => $payment->buyer_id,
                'vendor_id' => $refund->vendor_id,
                'amount_minor' => $refund->amount_minor,
                'currency' => $payment->currency,
                'vendor_currency' => $refund->vendor_currency,
                'vendor_amount_minor' => $refund->vendor_amount_minor,
                'commission_reversed_minor' => $refund->commission_reversed_minor,
                'reason' => $refund->reason,
            ]);

            return $refund;
        });
    }
}
