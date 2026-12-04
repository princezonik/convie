<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Platform\Events\Events;
use App\Support\Stock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InternalProductController extends Controller
{
    /** Current snapshot of products for cart and checkout. */
    public function lookup(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'];

        $products = Product::withTrashed()->with('vendor')->whereIn('id', $ids)->get()->map(fn (Product $p) => [
            'id' => $p->id,
            'vendor_id' => $p->vendor_id,
            'vendor_name' => $p->vendor?->name,
            'name' => $p->name,
            'category' => $p->category,
            'price_minor' => $p->price_minor,
            'currency' => $p->currency,
            'stock' => $p->stock,
            'image' => $p->images[0] ?? null,
            'available' => $p->isVisible(),
        ]);

        return response()->json(['data' => $products->values()]);
    }

    public function reserve(Request $request, Stock $stock): JsonResponse
    {
        $data = $request->validate([
            'reservation_key' => ['required', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $short = $stock->reserve($data['reservation_key'], $data['items']);

        return $short
            ? response()->json(['message' => 'Not enough stock.', 'short' => $short], 409)
            : response()->json(['message' => 'Reserved.']);
    }

    public function release(Request $request, Stock $stock): JsonResponse
    {
        $key = $request->validate(['reservation_key' => ['required', 'string', 'max:64']])['reservation_key'];

        return response()->json(['message' => 'Released.', 'released' => $stock->release($key)]);
    }

    /** Moderation queue for admin. */
    public function index(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', 'in:pending_review,active,rejected']])['status'] ?? null;

        $page = Product::with('vendor')->when($status, fn ($q) => $q->where('status', $status))->oldest()->paginate(50);
        $page->getCollection()->transform(fn (Product $p) => $p->toApi());

        return response()->json($page);
    }

    public function moderate(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:active,rejected'],
            'reason' => ['required_if:status,rejected', 'nullable', 'string', 'max:500'],
        ]);

        $product = Product::with('vendor')->findOrFail($id);

        DB::transaction(function () use ($product, $data) {
            $product->status = $data['status'];
            $product->rejection_reason = $data['status'] === Product::REJECTED ? $data['reason'] : null;
            $product->approved_at ??= $data['status'] === Product::ACTIVE ? now() : null;
            $product->save();

            Events::publish('product.moderated', [
                'product_id' => $product->id,
                'vendor_id' => $product->vendor_id,
                'name' => $product->name,
                'status' => $product->status,
                'reason' => $product->rejection_reason,
            ]);
        });

        return response()->json(['data' => $product->toApi()]);
    }
}
