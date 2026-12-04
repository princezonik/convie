<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CartTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    /** Fake product-service catalogue, editable per test. */
    private array $catalog = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = [
            1 => ['id' => 1, 'vendor_id' => 10, 'vendor_name' => 'Ada Crafts', 'name' => 'Tote', 'category' => 'crafts', 'price_minor' => 500000, 'currency' => 'NGN', 'stock' => 5, 'image' => null, 'available' => true],
            2 => ['id' => 2, 'vendor_id' => 10, 'vendor_name' => 'Ada Crafts', 'name' => 'Beads', 'category' => 'crafts', 'price_minor' => 150000, 'currency' => 'NGN', 'stock' => 2, 'image' => null, 'available' => true],
            3 => ['id' => 3, 'vendor_id' => 20, 'vendor_name' => 'Kofi Kente', 'name' => 'Kente', 'category' => 'fashion', 'price_minor' => 30000, 'currency' => 'GHS', 'stock' => 9, 'image' => null, 'available' => true],
        ];

        Http::fake(['gateway.test/api/internal/products/lookup' => function (ClientRequest $r) {
            return Http::response(['data' => array_values(array_intersect_key($this->catalog, array_flip($r['ids'])))]);
        }]);
    }

    public function test_add_items_and_see_them_grouped_by_vendor(): void
    {
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 2])->assertCreated();
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 3, 'quantity' => 1])->assertCreated();
        $cart = $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 1])->json('data');

        $this->assertSame(4, $cart['item_count']);
        $this->assertCount(2, $cart['vendors']);
        $this->assertSame(['vendor_id' => 10, 'currency' => 'NGN', 'subtotal_minor' => 1500000], array_intersect_key($cart['vendors'][0], array_flip(['vendor_id', 'currency', 'subtotal_minor'])));
        $this->assertSame(3, $cart['vendors'][0]['items'][0]['quantity']);
        $this->assertSame('GHS', $cart['vendors'][1]['currency']);
        $this->assertFalse($cart['has_issues']);
    }

    public function test_stock_and_availability_are_checked_on_add(): void
    {
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 2, 'quantity' => 3])->assertUnprocessable()->assertJsonPath('message', 'Only 2 left in stock.');
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 999, 'quantity' => 1])->assertUnprocessable();
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 21])->assertUnprocessable();
    }

    public function test_cart_flags_price_changes_and_problems(): void
    {
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 2])->assertCreated();
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 2, 'quantity' => 2])->assertCreated();

        $this->catalog[1]['price_minor'] = 550000;
        $this->catalog[2]['stock'] = 1;

        $cart = $this->actingAsUser(5)->getJson('/api/cart')->json('data');
        $items = collect($cart['vendors'][0]['items'])->keyBy('product_id');

        $this->assertSame(['price_changed'], $items[1]['issues']);
        $this->assertSame(550000, $items[1]['price_minor']);
        $this->assertSame(['insufficient_stock'], $items[2]['issues']);
        $this->assertTrue($cart['has_issues']);

        // Updating the quantity accepts the new price.
        $this->actingAsUser(5)->patchJson("/api/cart/items/{$items[1]['id']}", ['quantity' => 1])->assertOk();
        $this->assertSame([], collect($this->actingAsUser(5)->getJson('/api/cart')->json('data.vendors.0.items'))->firstWhere('product_id', 1)['issues']);
    }

    public function test_items_are_private_to_their_owner(): void
    {
        $id = $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 1])->json('data.vendors.0.items.0.id');

        $this->actingAsUser(6)->deleteJson("/api/cart/items/{$id}")->assertNotFound();
        $this->actingAsUser(5)->deleteJson("/api/cart/items/{$id}")->assertOk()->assertJsonPath('data.item_count', 0);
    }

    public function test_internal_cart_for_checkout(): void
    {
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 1])->assertCreated();

        $this->getJson('/api/internal/cart/5')->assertUnauthorized();
        $this->withHeader('X-Service-Key', 'test-key')->getJson('/api/internal/cart/5')->assertOk()->assertJsonPath('data.item_count', 1);
    }

    public function test_paid_order_removes_only_purchased_products(): void
    {
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 1])->assertCreated();
        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 3, 'quantity' => 1])->assertCreated();

        $this->deliverEvent('order.paid', ['order_id' => 1, 'buyer_id' => 5, 'sub_orders' => [
            ['sub_order_id' => 1, 'vendor_id' => 10, 'items' => [['product_id' => 1, 'quantity' => 1]]],
        ]]);

        $this->assertSame([3], Cart::first()->items()->pluck('product_id')->all());
    }

    public function test_product_service_outage_is_503(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));

        $this->actingAsUser(5)->postJson('/api/cart/items', ['product_id' => 1, 'quantity' => 1])->assertStatus(503);
    }
}
