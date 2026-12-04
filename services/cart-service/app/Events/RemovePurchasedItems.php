<?php

namespace App\Events;

use App\Models\Cart;

/** order.paid → take what was bought out of the cart. Items added since stay. */
class RemovePurchasedItems
{
    public function handle(array $data): void
    {
        $cart = Cart::where('user_id', $data['buyer_id'])->first();

        if (! $cart) {
            return;
        }

        $productIds = collect($data['sub_orders'] ?? [])->flatMap(fn ($s) => collect($s['items'] ?? [])->pluck('product_id'))->all();

        $cart->items()->whereIn('product_id', $productIds)->delete();
    }
}
