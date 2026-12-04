<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Support\Payments;
use App\Support\Transfers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InternalPaymentController extends Controller
{
    public function store(Request $request, Payments $payments): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'integer'],
            'order_number' => ['nullable', 'string', 'max:20'],
            'buyer_id' => ['required', 'integer'],
            'email' => ['required', 'email'],
            'country' => ['required', 'string', 'size:2'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
            'callback_url' => ['required', 'url'],
        ]);

        $payment = $payments->initialize($data);

        return response()->json(['data' => [
            'reference' => $payment->reference,
            'authorization_url' => $payment->authorization_url,
            'gateway' => $payment->gateway,
        ]], 201);
    }

    public function refund(Request $request, string $reference, Payments $payments): JsonResponse
    {
        $data = $request->validate([
            'sub_order_id' => ['required', 'integer'],
            'vendor_id' => ['required', 'integer'],
            'buyer_id' => ['nullable', 'integer'],
            'order_id' => ['nullable', 'integer'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'vendor_currency' => ['required', 'string', 'size:3'],
            'vendor_amount_minor' => ['required', 'integer', 'min:0'],
            'commission_reversed_minor' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $refund = $payments->refund(Payment::where('reference', $reference)->firstOrFail(), $data);

        return response()->json(['data' => ['refund_id' => $refund->id, 'status' => $refund->status, 'amount_minor' => $refund->amount_minor]], 201);
    }

    public function transfer(Request $request, Transfers $transfers): JsonResponse
    {
        $data = $request->validate([
            'payout_id' => ['required', 'integer'],
            'vendor_id' => ['required', 'integer'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        $transfer = $transfers->send($data);

        return response()->json(['data' => $transfer->only(['reference', 'payout_id', 'status', 'gateway', 'failure_reason'])], 201);
    }
}
