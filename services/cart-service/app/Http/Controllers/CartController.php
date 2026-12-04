<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\CartItem;
use App\Support\CartView;
use App\Support\Catalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartView $view, private readonly Catalog $catalog) {}

    public function show(Request $request): JsonResponse
    {
        return $this->respond($request);
    }

    public function add(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartView::MAX_PER_LINE],
        ]);

        $product = $this->catalog->lookup([$data['product_id']])->get($data['product_id']);
        abort_unless($product && $product['available'], 422, 'This product is not available.');

        $cart = Cart::forUser($request->user()->id);
        $item = $cart->items()->where('product_id', $product['id'])->first();
        $quantity = ($item?->quantity ?? 0) + $data['quantity'];

        abort_if($quantity > CartView::MAX_PER_LINE, 422, 'You can buy at most '.CartView::MAX_PER_LINE.' of one product per order.');
        abort_if($quantity > $product['stock'], 422, "Only {$product['stock']} left in stock.");

        CartItem::updateOrCreate(['cart_id' => $cart->id, 'product_id' => $product['id']], [
            'vendor_id' => $product['vendor_id'],
            'quantity' => $quantity,
            'price_minor_at_add' => $product['price_minor'],
            'currency' => $product['currency'],
        ]);

        return $this->respond($request, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:'.CartView::MAX_PER_LINE]]);
        $item = $this->own($request, $id);

        $product = $this->catalog->lookup([$item->product_id])->get($item->product_id);
        abort_unless($product && $product['available'], 422, 'This product is no longer available. Remove it from your cart.');
        abort_if($data['quantity'] > $product['stock'], 422, "Only {$product['stock']} left in stock.");

        // Changing the quantity also accepts today's price.
        $item->update(['quantity' => $data['quantity'], 'price_minor_at_add' => $product['price_minor']]);

        return $this->respond($request);
    }

    public function remove(Request $request, int $id): JsonResponse
    {
        $this->own($request, $id)->delete();

        return $this->respond($request);
    }

    public function clear(Request $request): JsonResponse
    {
        Cart::forUser($request->user()->id)->items()->delete();

        return $this->respond($request);
    }

    private function own(Request $request, int $id): CartItem
    {
        return CartItem::whereKey($id)
            ->whereHas('cart', fn ($q) => $q->where('user_id', $request->user()->id))
            ->firstOrFail();
    }

    private function respond(Request $request, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->view->build(Cart::forUser($request->user()->id))], $status);
    }
}
