<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\VendorProjection;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private const OWNER = 100;

    private function approveVendor(int $vendorId = 1, int $owner = self::OWNER, string $currency = 'NGN'): void
    {
        $this->deliverEvent('vendor.approved', [
            'vendor_id' => $vendorId, 'owner_user_id' => $owner, 'business_name' => "Vendor {$vendorId}",
            'slug' => "vendor-{$vendorId}", 'country' => 'NG', 'currency' => $currency,
        ]);
    }

    private function asVendor(int $owner = self::OWNER): static
    {
        return $this->actingAsUser($owner, ['buyer', 'vendor_owner']);
    }

    private function internal(): static
    {
        return $this->withHeader('X-Service-Key', 'test-key');
    }

    public function test_catalogue_shows_only_active_products_of_approved_vendors(): void
    {
        $this->approveVendor(1);
        $this->approveVendor(2, 200);
        Product::factory()->count(2)->create(['vendor_id' => 1]);
        Product::factory()->pending()->create(['vendor_id' => 1]);
        $hidden = Product::factory()->create(['vendor_id' => 2]);

        $this->deliverEvent('vendor.suspended', ['vendor_id' => 2, 'reason' => 'x']);

        $this->getJson('/api/products')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.vendor.name', 'Vendor 1');
        $this->getJson("/api/products/{$hidden->id}")->assertNotFound();

        $this->deliverEvent('vendor.reinstated', ['vendor_id' => 2]);
        $this->getJson("/api/products/{$hidden->id}")->assertOk();
    }

    public function test_search_filter_and_sort(): void
    {
        $this->approveVendor();
        Product::factory()->create(['name' => 'Ankara Shirt', 'price_minor' => 500000, 'category' => 'fashion']);
        Product::factory()->create(['name' => 'Ankara Dress', 'price_minor' => 1500000, 'category' => 'fashion']);
        Product::factory()->create(['name' => 'Laptop Bag', 'price_minor' => 900000, 'category' => 'crafts']);

        $this->getJson('/api/products?q=ankara&sort=price_desc')->assertJsonPath('total', 2)->assertJsonPath('data.0.name', 'Ankara Dress');
        $this->getJson('/api/products?min_price=600000&max_price=1000000')->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Laptop Bag');
        $this->getJson('/api/products?category=fashion')->assertJsonPath('total', 2);
        $this->getJson('/api/products/categories')->assertOk()->assertJsonFragment(['key' => 'fashion']);
    }

    public function test_only_approved_vendors_can_list_and_new_vendors_go_to_review(): void
    {
        $payload = ['name' => 'Shea Butter 500g', 'category' => 'beauty', 'price_minor' => 250050, 'stock' => 10];

        $this->actingAsUser(self::OWNER)->postJson('/api/products', $payload)->assertForbidden(); // no vendor_owner role
        $this->asVendor()->postJson('/api/products', $payload)->assertForbidden(); // role but no approved vendor yet

        $this->approveVendor();
        $this->asVendor()->postJson('/api/products', $payload + ['vendor_id' => 99, 'currency' => 'USD'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending_review')
            ->assertJsonPath('data.vendor_id', 1)
            ->assertJsonPath('data.currency', 'NGN')
            ->assertJsonPath('data.slug', 'shea-butter-500g');

        $this->getJson('/api/products')->assertJsonPath('total', 0);
    }

    public function test_vendor_with_ten_approved_listings_publishes_directly(): void
    {
        $this->approveVendor();
        Product::factory()->count(10)->create(['vendor_id' => 1]);

        $this->asVendor()->postJson('/api/products', ['name' => 'Eleventh', 'category' => 'crafts', 'price_minor' => 1000])
            ->assertCreated()->assertJsonPath('data.status', 'active');
    }

    public function test_moderation_publishes_event_and_rejected_edit_returns_to_review(): void
    {
        $this->approveVendor();
        $id = $this->asVendor()->postJson('/api/products', ['name' => 'Tote', 'category' => 'crafts', 'price_minor' => 1000])->json('data.id');

        $this->internal()->postJson("/api/internal/products/{$id}/moderate", ['status' => 'rejected'])->assertUnprocessable();
        $this->internal()->postJson("/api/internal/products/{$id}/moderate", ['status' => 'rejected', 'reason' => 'Blurry photo'])->assertOk();
        $this->assertEventPublished('product.moderated', fn ($e) => $e['status'] === 'rejected' && $e['reason'] === 'Blurry photo');

        $this->asVendor()->patchJson("/api/products/{$id}", ['images' => ['https://img.example.com/tote.jpg']])
            ->assertOk()->assertJsonPath('data.status', 'pending_review');

        $this->internal()->getJson('/api/internal/products?status=pending_review')->assertJsonPath('total', 1);
        $this->internal()->postJson("/api/internal/products/{$id}/moderate", ['status' => 'active'])->assertOk();
        $this->getJson("/api/products/{$id}")->assertOk();
    }

    public function test_vendors_cannot_touch_each_others_products(): void
    {
        $this->approveVendor(1);
        $this->approveVendor(2, 200);
        $product = Product::factory()->create(['vendor_id' => 1]);

        $this->asVendor(200)->patchJson("/api/products/{$product->id}", ['price_minor' => 5000])->assertForbidden();
        $this->asVendor(200)->deleteJson("/api/products/{$product->id}")->assertForbidden();
        $this->asVendor()->deleteJson("/api/products/{$product->id}")->assertOk();
        $this->assertSoftDeleted($product);
    }

    public function test_lookup_returns_current_snapshot(): void
    {
        $this->approveVendor();
        $a = Product::factory()->create(['price_minor' => 1000, 'stock' => 3]);
        $b = Product::factory()->pending()->create();

        $data = collect($this->internal()->postJson('/api/internal/products/lookup', ['ids' => [$a->id, $b->id, 999]])->assertOk()->json('data'))->keyBy('id');

        $this->assertCount(2, $data);
        $this->assertTrue($data[$a->id]['available']);
        $this->assertSame('Vendor 1', $data[$a->id]['vendor_name']);
        $this->assertFalse($data[$b->id]['available']);
    }

    public function test_reservation_is_all_or_nothing_idempotent_and_released_on_cancel(): void
    {
        $this->approveVendor();
        $a = Product::factory()->create(['stock' => 5]);
        $b = Product::factory()->create(['stock' => 1]);

        $this->internal()->postJson('/api/internal/products/reserve', [
            'reservation_key' => 'CNV-1', 'items' => [['product_id' => $a->id, 'quantity' => 2], ['product_id' => $b->id, 'quantity' => 2]],
        ])->assertStatus(409)->assertJsonPath('short.0.product_id', $b->id);
        $this->assertSame(5, $a->fresh()->stock);

        $items = [['product_id' => $a->id, 'quantity' => 2], ['product_id' => $b->id, 'quantity' => 1]];
        $this->internal()->postJson('/api/internal/products/reserve', ['reservation_key' => 'CNV-2', 'items' => $items])->assertOk();
        $this->internal()->postJson('/api/internal/products/reserve', ['reservation_key' => 'CNV-2', 'items' => $items])->assertOk();
        $this->assertSame([3, 0], [$a->fresh()->stock, $b->fresh()->stock]);

        $this->deliverEvent('order.cancelled', ['order_id' => 1, 'number' => 'CNV-2', 'reason' => 'expired', 'items' => []]);
        $this->deliverEvent('order.cancelled', ['order_id' => 1, 'number' => 'CNV-2', 'reason' => 'expired', 'items' => []]);
        $this->assertSame([5, 1], [$a->fresh()->stock, $b->fresh()->stock]);
    }

    public function test_internal_routes_need_the_service_key(): void
    {
        $this->postJson('/api/internal/products/lookup', ['ids' => [1]])->assertUnauthorized();
    }
}
