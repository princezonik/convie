<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\SubOrder;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderFlowTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private array $cartVendors = [];
    private int $reserveStatus = 200;
    private int $paymentStatus = 201;
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->cartVendors = [[
            'vendor_id' => 10, 'vendor_name' => 'Ada Crafts', 'currency' => 'NGN', 'subtotal_minor' => 1150000,
            'items' => [
                $this->line(1, 'Tote', 500000, 2, 'crafts'),
                $this->line(2, 'Beads', 150000, 1, 'crafts'),
            ],
        ]];

        Http::fake(function (ClientRequest $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $this->calls[] = [$path, $r->data()];

            return match (true) {
                str_starts_with($path, '/api/internal/cart/') => Http::response(['data' => [
                    'vendors' => $this->cartVendors,
                    'item_count' => collect($this->cartVendors)->flatMap(fn ($v) => $v['items'])->sum('quantity'),
                    'has_issues' => false,
                ]]),
                $path === '/api/internal/products/reserve' => Http::response(['message' => 'x', 'short' => []], $this->reserveStatus),
                $path === '/api/internal/products/release' => Http::response(['released' => 2]),
                $path === '/api/internal/payments' => Http::response(['data' => [
                    'reference' => 'pay_abc', 'authorization_url' => 'https://pay.example/abc', 'gateway' => 'fake',
                ]], $this->paymentStatus),
                str_contains($path, '/refunds') => Http::response(['data' => ['refund_id' => 1]], 201),
                default => Http::response(['message' => 'unexpected '.$path], 500),
            };
        });
    }

    private function line(int $productId, string $name, int $price, int $qty, string $category, array $issues = []): array
    {
        return ['id' => $productId, 'product_id' => $productId, 'vendor_id' => 10, 'category' => $category, 'name' => $name,
            'image' => null, 'quantity' => $qty, 'price_minor' => $price, 'currency' => 'NGN', 'stock' => 10, 'issues' => $issues];
    }

    private function address(string $country = 'NG'): array
    {
        return ['shipping_address' => ['name' => 'Bola Ade', 'line1' => '3 Marina', 'city' => 'Lagos', 'country' => $country, 'phone' => '+2348011111111']];
    }

    private function checkout(string $country = 'NG'): \Illuminate\Testing\TestResponse
    {
        return $this->actingAsUser(5)->postJson('/api/checkout', $this->address($country));
    }

    private function paid(Order $order): void
    {
        $this->deliverEvent('payment.succeeded', ['reference' => 'pay_abc', 'order_id' => $order->id,
            'amount_minor' => $order->total_minor, 'currency' => $order->currency, 'gateway' => 'fake', 'paid_at' => now()->toIso8601ZuluString()]);
    }

    public function test_same_currency_checkout_prices_commission_and_starts_payment(): void
    {
        $res = $this->checkout()->assertCreated()
            ->assertJsonPath('data.payment.authorization_url', 'https://pay.example/abc')
            ->assertJsonPath('data.order.status', 'pending_payment')
            ->assertJsonPath('data.order.currency', 'NGN')
            ->assertJsonPath('data.order.total_minor', 1150000 + 300000);

        $sub = SubOrder::first();
        $this->assertSame([1150000, 300000, 92000, 1358000, 1450000], [$sub->subtotal_minor, $sub->shipping_minor, $sub->commission_minor, $sub->vendor_net_minor, $sub->charged_total_minor]);
        $this->assertSame('1.0000000000', (string) $sub->fx_rate);

        $number = $res->json('data.order.number');
        $this->assertMatchesRegularExpression('/^CNV-[A-HJ-NP-Z2-9]{6}$/', $number);

        $reserve = collect($this->calls)->firstWhere(0, '/api/internal/products/reserve')[1];
        $this->assertSame($number, $reserve['reservation_key']);
        $this->assertSame(3, collect($reserve['items'])->sum('quantity'));

        $payment = collect($this->calls)->firstWhere(0, '/api/internal/payments')[1];
        $this->assertSame([1450000, 'NGN', 'user5@example.com'], [$payment['amount_minor'], $payment['currency'], $payment['email']]);
        $this->assertStringContainsString('/checkout/return?order=', $payment['callback_url']);
        $this->assertSame('pay_abc', Order::first()->payment_reference);
    }

    public function test_cross_border_checkout_converts_up_with_spread_and_keeps_vendor_side_in_naira(): void
    {
        $this->checkout('GB')->assertCreated()->assertJsonPath('data.order.currency', 'GBP');

        $sub = SubOrder::first();
        $rate = (0.79 / 1550) * 1.015;

        $this->assertSame('0.0150', (string) $sub->fx_spread);
        $this->assertSame(1358000, $sub->vendor_net_minor, 'Vendor side stays in NGN');
        $expected = (int) ceil(500000 * $rate) * 2 + (int) ceil(150000 * $rate) + (int) ceil(300000 * $rate);
        $this->assertSame($expected, $sub->charged_total_minor);
        $this->assertSame($expected, Order::first()->total_minor);
    }

    public function test_multi_vendor_cart_makes_one_order_with_sub_order_per_vendor(): void
    {
        $this->cartVendors[] = ['vendor_id' => 20, 'vendor_name' => 'Kofi Kente', 'currency' => 'GHS', 'subtotal_minor' => 30000,
            'items' => [array_merge($this->line(3, 'Kente', 30000, 1, 'fashion'), ['vendor_id' => 20, 'currency' => 'GHS'])]];

        $this->checkout()->assertCreated()->assertJsonCount(2, 'data.order.sub_orders');

        $ghs = SubOrder::where('vendor_currency', 'GHS')->first();
        $this->assertSame(30000 + 3000 - 2400, $ghs->vendor_net_minor);
        $this->assertSame(Order::first()->total_minor, SubOrder::sum('charged_total_minor'));
    }

    public function test_checkout_rejects_empty_cart_problem_items_and_unknown_countries(): void
    {
        $this->checkout('ZZ')->assertUnprocessable();

        $this->cartVendors[0]['items'][0]['issues'] = ['insufficient_stock'];
        $this->checkout()->assertStatus(409);

        $this->cartVendors = [];
        $this->checkout()->assertUnprocessable()->assertJsonPath('message', 'Your cart is empty.');
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_price_changes_are_accepted_at_current_price(): void
    {
        $this->cartVendors[0]['items'][0]['issues'] = ['price_changed'];
        $this->checkout()->assertCreated();
    }

    public function test_sold_out_during_checkout_creates_no_order(): void
    {
        $this->reserveStatus = 409;
        $this->checkout()->assertStatus(409);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_payment_service_down_cancels_order_and_releases_stock(): void
    {
        $this->paymentStatus = 500;
        $this->checkout()->assertStatus(503);

        $this->assertSame('cancelled', Order::first()->status);
        $event = $this->assertEventPublished('order.cancelled');
        $this->assertSame(['payment_unavailable', Order::first()->number], [$event['reason'], $event['number']]);
    }

    public function test_successful_payment_marks_paid_once_and_publishes_full_breakdown(): void
    {
        $this->checkout()->assertCreated();
        $order = Order::first();

        $this->paid($order);
        $this->paid($order); // a second, distinct event for the same payment changes nothing

        $this->assertSame('paid', $order->fresh()->status);
        $this->assertCount(1, $this->publishedEvents('order.paid'));

        $event = $this->assertEventPublished('order.paid');
        $sub = $event['sub_orders'][0];
        $this->assertSame([5, 'NGN', 1450000], [$event['buyer_id'], $event['currency'], $event['total_minor']]);
        $this->assertSame([92000, 1358000, 1450000, 'NGN'], [$sub['commission_minor'], $sub['vendor_net_minor'], $sub['charged_total_minor'], $sub['vendor_currency']]);
        $this->assertSame([1, 2], array_column($sub['items'], 'product_id'));
    }

    public function test_payment_with_wrong_amount_does_not_mark_paid(): void
    {
        $this->checkout()->assertCreated();
        $order = Order::first();

        $this->deliverEvent('payment.succeeded', ['reference' => 'pay_abc', 'order_id' => $order->id, 'amount_minor' => 1, 'currency' => 'NGN']);

        $this->assertSame('pending_payment', $order->fresh()->status);
        $this->assertEventNotPublished('order.paid');
    }

    public function test_failed_payment_and_expiry_cancel_and_release_stock(): void
    {
        $this->checkout()->assertCreated();
        $this->deliverEvent('payment.failed', ['reference' => 'pay_abc', 'order_id' => Order::first()->id, 'reason' => 'Declined']);
        $this->assertSame(['cancelled', 'payment_failed'], [Order::first()->status, Order::first()->cancel_reason]);
        $this->assertSame([['product_id' => 1, 'quantity' => 2], ['product_id' => 2, 'quantity' => 1]], $this->assertEventPublished('order.cancelled')['items']);

        $this->checkout()->assertCreated();
        $this->travel(31)->minutes();
        $this->artisan('orders:expire')->assertSuccessful();
        $this->assertSame('expired', Order::latest('id')->first()->cancel_reason);
    }

    public function test_buyer_can_cancel_only_unpaid_orders_and_sees_only_their_own(): void
    {
        $id = $this->checkout()->json('data.order.id');

        $this->actingAsUser(6)->getJson("/api/orders/{$id}")->assertNotFound();
        $this->actingAsUser(5)->getJson('/api/orders')->assertJsonPath('total', 1);

        $this->paid(Order::find($id));
        $this->actingAsUser(5)->postJson("/api/orders/{$id}/cancel")->assertStatus(409);
    }

    public function test_vendor_ships_buyer_confirms_and_order_completes(): void
    {
        $this->deliverEvent('vendor.approved', ['vendor_id' => 10, 'owner_user_id' => 100, 'business_name' => 'Ada Crafts']);
        $this->checkout()->assertCreated();
        $order = Order::first();
        $sub = SubOrder::first();

        $vendor = fn () => $this->actingAsUser(100, ['buyer', 'vendor_owner']);

        $vendor()->getJson('/api/vendor/orders')->assertJsonPath('total', 0); // unpaid: hidden
        $this->paid($order);
        $vendor()->getJson('/api/vendor/orders')->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.vendor_net_minor', 1358000)
            ->assertJsonPath('data.0.shipping_address.city', 'Lagos');

        $this->actingAsUser(200, ['buyer', 'vendor_owner'])->postJson("/api/vendor/orders/{$sub->id}/ship", ['carrier' => 'GIG', 'tracking_number' => 'X'])->assertForbidden();
        $this->actingAsUser(5)->postJson("/api/orders/{$order->id}/sub-orders/{$sub->id}/confirm-delivery")->assertStatus(409);

        $vendor()->postJson("/api/vendor/orders/{$sub->id}/ship", ['carrier' => 'GIG Logistics', 'tracking_number' => 'GIG123'])->assertOk();
        $this->assertEventPublished('order.shipped', fn ($e) => $e['tracking_number'] === 'GIG123' && $e['buyer_id'] === 5);

        $this->actingAsUser(5)->postJson("/api/orders/{$order->id}/sub-orders/{$sub->id}/confirm-delivery")->assertOk()
            ->assertJsonPath('data.status', 'completed');
        $delivered = $this->assertEventPublished('order.delivered');
        $this->assertSame([[1, 2], false], [$delivered['product_ids'], $delivered['auto_confirmed']]);
    }

    public function test_shipped_orders_auto_confirm_after_fourteen_days(): void
    {
        $this->deliverEvent('vendor.approved', ['vendor_id' => 10, 'owner_user_id' => 100, 'business_name' => 'Ada Crafts']);
        $this->checkout()->assertCreated();
        $this->paid(Order::first());
        $this->actingAsUser(100, ['vendor_owner'])->postJson('/api/vendor/orders/'.SubOrder::first()->id.'/ship', ['carrier' => 'GIG', 'tracking_number' => '1'])->assertOk();

        $this->travel(15)->days();
        $this->artisan('orders:auto-confirm')->assertSuccessful();

        $this->assertSame('delivered', SubOrder::first()->status);
        $this->assertTrue($this->assertEventPublished('order.delivered')['auto_confirmed']);
    }

    public function test_internal_refund_asks_payment_with_vendor_side_amounts(): void
    {
        $this->checkout()->assertCreated();
        $order = Order::first();
        $sub = SubOrder::first();

        $this->withHeader('X-Service-Key', 'test-key')->postJson("/api/internal/orders/{$order->id}/sub-orders/{$sub->id}/refund", ['reason' => 'x'])->assertStatus(409);

        $this->paid($order);
        $this->withHeader('X-Service-Key', 'test-key')->postJson("/api/internal/orders/{$order->id}/sub-orders/{$sub->id}/refund", ['reason' => 'Not delivered'])->assertCreated();

        $refund = collect($this->calls)->first(fn ($c) => str_contains($c[0], '/refunds'));
        $this->assertSame('/api/internal/payments/pay_abc/refunds', $refund[0]);
        $this->assertSame([1450000, 1358000, 92000, 'NGN'], [$refund[1]['amount_minor'], $refund[1]['vendor_amount_minor'], $refund[1]['commission_reversed_minor'], $refund[1]['vendor_currency']]);

        $this->deliverEvent('payment.refunded', ['sub_order_id' => $sub->id, 'amount_minor' => 1450000]);
        $this->assertSame(['refunded', 'completed'], [$sub->fresh()->status, $order->fresh()->status]);

        $this->withHeader('X-Service-Key', 'test-key')->getJson("/api/internal/orders/{$order->number}")->assertOk()->assertJsonPath('data.buyer_email', 'user5@example.com');
    }
}
