<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Models\Product;
use App\Models\VendorProjection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /** Public catalogue: visible products with search, filters and sort. */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:40'],
            'vendor_id' => ['nullable', 'integer'],
            'min_price' => ['nullable', 'integer', 'min:0'],
            'max_price' => ['nullable', 'integer', 'min:0'],
            'sort' => ['nullable', 'in:newest,price_asc,price_desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Product::visible()->with('vendor')
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['vendor_id'] ?? null, fn ($q, $v) => $q->where('vendor_id', $v))
            ->when(isset($filters['min_price']), fn ($q) => $q->where('price_minor', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn ($q) => $q->where('price_minor', '<=', $filters['max_price']));

        match ($filters['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('price_minor')->orderBy('id'),
            'price_desc' => $query->orderByDesc('price_minor')->orderBy('id'),
            default => $query->latest()->orderByDesc('id'),
        };

        $page = $query->paginate($filters['per_page'] ?? 24)->withQueryString();
        $page->getCollection()->transform(fn (Product $p) => $p->toApi());

        return response()->json($page);
    }

    public function show(int $id): JsonResponse
    {
        $product = Product::visible()->with('vendor')->findOrFail($id);

        return response()->json(['data' => $product->toApi()]);
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => collect(config('catalog.categories'))
            ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()]);
    }

    /** The signed-in vendor's products in every status. */
    public function mine(Request $request): JsonResponse
    {
        $vendor = $this->vendor($request, allowSuspended: true);

        $page = Product::where('vendor_id', $vendor->vendor_id)->latest()->paginate(50);
        $page->getCollection()->transform(fn (Product $p) => $p->toApi());

        return response()->json($page);
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $vendor = $this->vendor($request);

        $product = new Product($request->validated());
        $product->vendor_id = $vendor->vendor_id;
        $product->currency = $vendor->currency;

        if ($this->trusted($vendor)) {
            $product->status = Product::ACTIVE;
            $product->approved_at = now();
        } else {
            $product->status = Product::PENDING_REVIEW;
        }

        $product->save();

        $message = $product->status === Product::ACTIVE
            ? 'Product listed.'
            : 'Product saved. It goes live once our team approves it, usually within a day.';

        return response()->json(['message' => $message, 'data' => $product->load('vendor')->toApi()], 201);
    }

    public function update(StoreProductRequest $request, int $id): JsonResponse
    {
        $product = $this->own($request, $id);
        $product->fill($request->validated());

        if ($product->status === Product::REJECTED) {
            $product->status = Product::PENDING_REVIEW; // fixed: back to the review queue
            $product->rejection_reason = null;
        }

        $product->save();

        return response()->json(['message' => 'Product updated.', 'data' => $product->load('vendor')->toApi()]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $this->own($request, $id)->delete();

        return response()->json(['message' => 'Product deleted.']);
    }

    private function vendor(Request $request, bool $allowSuspended = false): VendorProjection
    {
        $vendor = VendorProjection::where('owner_user_id', $request->user()->id)->first();

        abort_unless($vendor, 403, 'Your vendor account is not approved yet.');
        abort_if($vendor->status === 'suspended' && ! $allowSuspended, 403, 'Your vendor account is suspended.');

        return $vendor;
    }

    private function own(Request $request, int $id): Product
    {
        $vendor = $this->vendor($request);
        $product = Product::with('vendor')->findOrFail($id);
        abort_unless($product->vendor_id === $vendor->vendor_id, 403, 'You do not own this product.');

        return $product;
    }

    /** FR-09: the first N listings of a vendor are reviewed. */
    private function trusted(VendorProjection $vendor): bool
    {
        return Product::withTrashed()->where('vendor_id', $vendor->vendor_id)->whereNotNull('approved_at')->count()
            >= config('catalog.review_until_approved');
    }
}
