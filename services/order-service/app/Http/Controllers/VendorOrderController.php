<?php

namespace App\Http\Controllers;

use App\Models\SubOrder;
use App\Models\VendorProjection;
use App\Support\OrderLifecycle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A vendor's sub-orders. Unpaid ones are never shown: there is nothing to ship yet. */
class VendorOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', 'in:paid,shipped,delivered,refunded']])['status'] ?? null;

        $page = SubOrder::where('vendor_id', $this->vendorId($request))
            ->whereNotIn('status', [SubOrder::PENDING_PAYMENT, SubOrder::CANCELLED])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->with('items', 'order')->latest('id')->paginate(25);

        $page->getCollection()->transform(fn (SubOrder $s) => $s->toApi(forVendor: true));

        return response()->json($page);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        return response()->json(['data' => $this->own($request, $id)->toApi(forVendor: true)]);
    }

    public function ship(Request $request, int $id, OrderLifecycle $lifecycle): JsonResponse
    {
        $data = $request->validate([
            'carrier' => ['required', 'string', 'max:100'],
            'tracking_number' => ['required', 'string', 'max:100'],
        ]);

        $subOrder = $this->own($request, $id);
        $lifecycle->ship($subOrder, $data['carrier'], $data['tracking_number']);

        return response()->json(['message' => 'Marked shipped. The buyer has been told.', 'data' => $subOrder->refresh()->toApi(forVendor: true)]);
    }

    private function vendorId(Request $request): int
    {
        $vendor = VendorProjection::where('owner_user_id', $request->user()->id)->first();
        abort_unless($vendor, 403, 'Your vendor account is not approved yet.');

        return $vendor->vendor_id;
    }

    private function own(Request $request, int $id): SubOrder
    {
        return SubOrder::where('vendor_id', $this->vendorId($request))
            ->whereNotIn('status', [SubOrder::PENDING_PAYMENT, SubOrder::CANCELLED])
            ->with('items', 'order')->findOrFail($id);
    }
}
