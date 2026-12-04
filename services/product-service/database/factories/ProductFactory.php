<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\VendorProjection;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'vendor_id' => fn () => VendorProjection::firstOrCreate(['vendor_id' => 1], [
                'owner_user_id' => 100, 'name' => 'Ada Crafts', 'slug' => 'ada-crafts', 'country' => 'NG', 'currency' => 'NGN', 'status' => 'approved',
            ])->vendor_id,
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'category' => 'crafts',
            'price_minor' => fake()->numberBetween(10_000, 10_000_000),
            'currency' => 'NGN',
            'stock' => fake()->numberBetween(1, 50),
            'images' => [],
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Product $product) {
            $product->status ??= Product::ACTIVE;
            $product->approved_at ??= $product->status === Product::ACTIVE ? now() : null;
        });
    }

    public function pending(): static
    {
        return $this->state(fn () => [])->afterMaking(fn (Product $p) => [$p->status = Product::PENDING_REVIEW, $p->approved_at = null]);
    }
}
