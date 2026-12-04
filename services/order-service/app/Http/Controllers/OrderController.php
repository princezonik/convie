<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\SubOrder;
use App\Support\OrderLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The buyer's orders. */
class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $page = Order::where('buyer_id', $request->user()->id)->with('subOrders.items')->latest('id')->paginate(20);
        $page->getCollection()->transform(fn (Order $o) => $o->toApi());

        return response()->json($page);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->own($request, $id)->toApi()]);
    }

    public function cancel(Request $request, int $id, OrderLifecycle $lifecycle): JsonResponse
    {
        $order = $this->own($request, $id);
        abort_unless($lifecycle->cancel($order, 'buyer_cancelled'), 409, 'Only unpaid orders can be cancelled.');

        return response()->json(['message' => 'Order cancelled.', 'data' => $order->refresh()->toApi()]);
    }

    public function confirmDelivery(Request $request, int $id, int $subOrderId, OrderLifecycle $lifecycle): JsonResponse
    {
        $order = $this->own($request, $id);
        $subOrder = $order->subOrders()->findOrFail($subOrderId);

        $lifecycle->deliver($subOrder);

        return response()->json(['message' => 'Thanks for confirming.', 'data' => $order->refresh()->toApi()]);
    }

    private function own(Request $request, int $id): Order
    {
        return Order::where('buyer_id', $request->user()->id)->findOrFail($id);
    }
}
