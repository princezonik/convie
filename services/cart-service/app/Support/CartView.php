<?php

namespace App\Support;

use App\Models\Cart;
use App\Models\CartItem;

/**
 * The cart as buyers and checkout see it: grouped by vendor, priced at today's
 * prices, with any problem flagged per line.
 */
class CartView
{
    public const MAX_PER_LINE = 20;

    public function __construct(private readonly Catalog $catalog) {}

    public function build(Cart $cart): array
    {
        $items = $cart->items()->get();
        $products = $this->catalog->lookup($items->pluck('product_id')->all());

        $vendors = [];
        $hasIssues = false;

        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $line = $this->line($item, $product);
            $hasIssues = $hasIssues || $line['issues'] !== [];

            $vendorId = $product['vendor_id'] ?? $item->vendor_id;
            $vendors[$vendorId] ??= [
                'vendor_id' => $vendorId,
                'vendor_name' => $product['vendor_name'] ?? null,
                'currency' => $line['currency'],
                'items' => [],
                'subtotal_minor' => 0,
            ];
            $vendors[$vendorId]['items'][] = $line;

            if ($line['issues'] === [] || $line['issues'] === ['price_changed']) {
                $vendors[$vendorId]['subtotal_minor'] += $line['line_total_minor'];
            }
        }

        return [
            'vendors' => array_values($vendors),
            'item_count' => (int) $items->sum('quantity'),
            'has_issues' => $hasIssues,
        ];
    }

    private function line(CartItem $item, ?array $product): array
    {
        $issues = [];

        if (! $product || ! $product['available']) {
            $issues[] = 'unavailable';
        } elseif ($product['stock'] < $item->quantity) {
            $issues[] = 'insufficient_stock';
        }

        $price = $product['price_minor'] ?? $item->price_minor_at_add;

        if ($product && $price !== $item->price_minor_at_add) {
            $issues[] = 'price_changed';
        }

        return [
            'id' => $item->id,
            'product_id' => $item->product_id,
            'vendor_id' => $product['vendor_id'] ?? $item->vendor_id,
            'category' => $product['category'] ?? null,
            'name' => $product['name'] ?? 'Unavailable product',
            'image' => $product['image'] ?? null,
            'quantity' => $item->quantity,
            'price_minor' => $price,
            'price_minor_at_add' => $item->price_minor_at_add,
            'currency' => $product['currency'] ?? $item->currency,
            'line_total_minor' => $price * $item->quantity,
            'stock' => $product['stock'] ?? 0,
            'issues' => $issues,
        ];
    }
}
