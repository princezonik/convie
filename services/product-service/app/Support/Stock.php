<?php

namespace App\Support;

use App\Models\Product;
use App\Models\StockReservation;
use Illuminate\Support\Facades\DB;

/**
 * Stock reservations keyed by order number: all-or-nothing, idempotent.
 */
class Stock
{
    /**
     * @param  array<int, array{product_id: int, quantity: int}>  $items
     * @return array<int, array> the short items (empty when reserved)
     */
    public function reserve(string $key, array $items): array
    {
        return DB::transaction(function () use ($key, $items) {
            if (StockReservation::where('reservation_key', $key)->exists()) {
                return []; // already reserved (or released) under this key: do nothing twice
            }

            $wanted = collect($items)->groupBy('product_id')->map->sum('quantity');
            $products = Product::with('vendor')->whereIn('id', $wanted->keys())->lockForUpdate()->get()->keyBy('id');
            $short = [];

            foreach ($wanted as $productId => $quantity) {
                $product = $products->get($productId);

                if (! $product || ! $product->isVisible() || $product->stock < $quantity) {
                    $short[] = [
                        'product_id' => (int) $productId,
                        'requested' => $quantity,
                        'available' => $product && $product->isVisible() ? $product->stock : 0,
                    ];
                }
            }

            if ($short) {
                return $short;
            }

            foreach ($wanted as $productId => $quantity) {
                $products[$productId]->decrement('stock', $quantity);
                StockReservation::create(['reservation_key' => $key, 'product_id' => $productId, 'quantity' => $quantity]);
            }

            return [];
        });
    }

    public function release(string $key): int
    {
        return DB::transaction(function () use ($key) {
            $reservations = StockReservation::where('reservation_key', $key)->where('status', 'reserved')->lockForUpdate()->get();

            foreach ($reservations as $reservation) {
                Product::withTrashed()->whereKey($reservation->product_id)->increment('stock', $reservation->quantity);
                $reservation->update(['status' => 'released']);
            }

            return $reservations->count();
        });
    }
}
