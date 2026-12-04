<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\SubOrder;
use App\Platform\Http\Internal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InternalOrderController extends Controller
{
    /** Any order, by id or number (admin). */
    public function show(string $id): JsonResponse
    {
        $order = Order::where('number', $id)->orWhere('id', ctype_digit($id) ? (int) $id : 0)->firstOrFail();

        return response()->json(['data' => $order->toApi() + [
            'buyer_id' => $order->buyer_id,
            'buyer_email' => $order->buyer_email,
            'payment_gateway' => $order->payment_gateway,
            'sub_orders_detail' => $order->subOrders->map->toApi(forVendor: true)->all(),
        ]]);
    }

    /**
     * Full refund of one sub-order (admin). The vendor-side amounts are worked out
     * here so payout-service can reverse the ledger exactly.
     */
    public function refund(Request $request, int $id, int $subOrderId): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'actor_id' => ['nullable', 'integer']]);

        $order = Order::findOrFail($id);
        $subOrder = $order->subOrders()->findOrFail($subOrderId);

        abort_unless(in_array($subOrder->status, [SubOrder::PAID, SubOrder::SHIPPED, SubOrder::DELIVERED], true), 409, "A {$subOrder->status} sub-order cannot be refunded.");

        $response = Internal::call('payment', fn ($http) => $http->post("/api/internal/payments/{$order->payment_reference}/refunds", [
            'sub_order_id' => $subOrder->id,
            'vendor_id' => $subOrder->vendor_id,
            'buyer_id' => $order->buyer_id,
            'order_id' => $order->id,
            'amount_minor' => $subOrder->charged_total_minor - $subOrder->refunded_minor,
            'vendor_currency' => $subOrder->vendor_currency,
            'vendor_amount_minor' => $subOrder->vendor_net_minor,
            'commission_reversed_minor' => $subOrder->commission_minor,
            'reason' => $data['reason'],
        ]), [409, 422]);

        abort_unless($response->successful(), $response->status(), (string) $response->json('message'));

        return response()->json(['message' => 'Refund requested.', 'data' => $response->json('data')], 201);
    }
}
