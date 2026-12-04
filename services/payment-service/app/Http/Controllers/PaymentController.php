<?php

namespace App\Http\Controllers;

use App\Gateways\GatewayManager;
use App\Models\Payment;
use App\Models\Transfer;
use App\Models\WebhookEvent;
use App\Support\Payments;
use App\Support\Transfers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    /** The buyer comes back from the gateway: re-check with the gateway, then answer. */
    public function show(Request $request, string $reference, Payments $payments): JsonResponse
    {
        $payment = Payment::where('reference', $reference)->where('buyer_id', $request->user()->id)->firstOrFail();

        return response()->json(['data' => $payments->confirm($payment)->toApi()]);
    }

    /** Gateways call this. Stored once per event key; the payment is then verified with the gateway. */
    public function webhook(Request $request, string $gateway, GatewayManager $gateways, Payments $payments, Transfers $transfers): JsonResponse
    {
        abort_unless(in_array($gateway, ['paystack', 'flutterwave'], true), 404);

        $parsed = $gateways->get($gateway)->parseWebhook($request);

        if (! $parsed) {
            logger()->warning("Rejected {$gateway} webhook with a bad signature.");

            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $event = DB::transaction(function () use ($gateway, $parsed, $request) {
            $event = WebhookEvent::where('gateway', $gateway)->where('event_key', $parsed['key'])->lockForUpdate()->first();

            return $event ?? WebhookEvent::create(['gateway' => $gateway, 'event_key' => $parsed['key'], 'payload' => $request->all()]);
        });

        if ($event->processed_at) {
            return response()->json(['message' => 'Already processed.']);
        }

        if ($parsed['kind'] === 'charge' && $payment = Payment::where('reference', $parsed['reference'])->first()) {
            $payments->confirm($payment);
        }

        if ($parsed['kind'] === 'transfer' && $transfer = Transfer::where('reference', $parsed['reference'])->first()) {
            $transfers->confirm($transfer);
        }

        $event->update(['processed_at' => now()]);

        return response()->json(['message' => 'OK']);
    }
}
