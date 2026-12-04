<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Transfer;
use App\Models\VendorSubaccount;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private const PAYSTACK_KEY = 'sk_test_paystack';

    private function internal(): static
    {
        return $this->withHeader('X-Service-Key', 'test-key');
    }

    private function init(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->internal()->postJson('/api/internal/payments', array_merge([
            'order_id' => 301, 'order_number' => 'CNV-ABC234', 'buyer_id' => 5, 'email' => 'bola@example.com',
            'country' => 'NG', 'amount_minor' => 1450000, 'currency' => 'NGN',
            'callback_url' => 'http://localhost:8000/checkout/return?order=301',
        ], $overrides));
    }

    private function useFake(): void
    {
        config(['payments.override' => 'fake', 'payments.gateways.fake.public_url' => 'http://localhost:8000']);
    }

    private function usePaystack(): void
    {
        config(['payments.gateways.paystack.secret_key' => self::PAYSTACK_KEY]);
    }

    private function paystackWebhook(array $body, ?string $signature = null): \Illuminate\Testing\TestResponse
    {
        $raw = json_encode($body);

        return $this->call('POST', '/api/payments/webhooks/paystack', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $signature ?? hash_hmac('sha512', $raw, self::PAYSTACK_KEY),
        ], $raw);
    }

    private function vendorDestination(string $country = 'NG', string $currency = 'NGN'): void
    {
        Http::fake(['gateway.test/api/internal/vendors/*/payout-destination' => Http::response(['data' => [
            'vendor_id' => 4, 'country' => $country, 'currency' => $currency, 'method' => 'bank', 'bank_code' => '058',
            'account_number' => '0123456789', 'account_name' => 'Ada Obi', 'provider' => null, 'business_name' => 'Ada Crafts', 'email' => 'a@x.ng',
        ]])]);
    }

    public function test_fake_gateway_happy_path_publishes_success_and_redirects_back(): void
    {
        $this->useFake();
        $url = $this->init()->assertCreated()->assertJsonPath('data.gateway', 'fake')->json('data.authorization_url');
        $reference = Payment::first()->reference;

        $this->assertSame("http://localhost:8000/api/payments/fake/{$reference}", $url);
        $this->get("/api/payments/fake/{$reference}")->assertOk()->assertSee('₦14,500.00');

        $this->post("/api/payments/fake/{$reference}", ['outcome' => 'success'])
            ->assertRedirect("http://localhost:8000/checkout/return?order=301&reference={$reference}");

        $this->assertSame('succeeded', Payment::first()->status);
        $event = $this->assertEventPublished('payment.succeeded');
        $this->assertSame([301, 1450000, 'NGN'], [$event['order_id'], $event['amount_minor'], $event['currency']]);
    }

    public function test_fake_decline_publishes_failure(): void
    {
        $this->useFake();
        $this->init()->assertCreated();
        $this->post('/api/payments/fake/'.Payment::first()->reference, ['outcome' => 'failed'])->assertRedirect();

        $this->assertEventPublished('payment.failed', fn ($e) => $e['order_id'] === 301);
    }

    public function test_retrying_initialise_for_the_same_order_returns_the_same_payment(): void
    {
        $this->useFake();
        $a = $this->init()->json('data.reference');
        $b = $this->init()->json('data.reference');

        $this->assertSame($a, $b);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_routes_nigeria_to_paystack_and_falls_back_to_flutterwave(): void
    {
        $this->usePaystack();
        config(['payments.gateways.flutterwave.secret_key' => 'FLWSECK_TEST']);

        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['status' => false, 'message' => 'down'], 503),
            'api.flutterwave.com/v3/payments' => Http::response(['data' => ['link' => 'https://checkout.flutterwave.com/x']]),
        ]);

        $this->init()->assertCreated()->assertJsonPath('data.gateway', 'flutterwave')->assertJsonPath('data.authorization_url', 'https://checkout.flutterwave.com/x');

        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), 'flutterwave.com/v3/payments') && $r['amount'] === 14500.0 && $r['tx_ref'] === Payment::first()->reference);
    }

    public function test_no_working_gateway_is_503(): void
    {
        $this->init()->assertStatus(503); // nothing configured
        $this->assertSame('failed', Payment::first()->status);
    }

    public function test_paystack_webhook_is_verified_by_signature_and_by_re_querying(): void
    {
        $this->usePaystack();
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['data' => ['authorization_url' => 'https://checkout.paystack.com/x', 'reference' => 'r']]),
            'api.paystack.co/transaction/verify/*' => Http::response(['data' => ['status' => 'success', 'amount' => 1450000, 'currency' => 'NGN', 'id' => 99, 'paid_at' => '2026-12-04T10:00:00Z']]),
        ]);

        $this->init()->assertCreated()->assertJsonPath('data.gateway', 'paystack');
        $reference = Payment::first()->reference;
        $body = ['event' => 'charge.success', 'data' => ['id' => 99, 'reference' => $reference, 'amount' => 1]];

        $this->paystackWebhook($body, 'forged')->assertUnauthorized();
        $this->assertSame('pending', Payment::first()->status);

        $this->paystackWebhook($body)->assertOk();
        $this->paystackWebhook($body)->assertOk()->assertJsonPath('message', 'Already processed.');

        $this->assertSame('succeeded', Payment::first()->status);
        $this->assertCount(1, $this->publishedEvents('payment.succeeded'));
        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), "/transaction/verify/{$reference}"));
    }

    public function test_gateway_success_for_the_wrong_amount_is_a_failure(): void
    {
        $this->usePaystack();
        Http::fake([
            'api.paystack.co/transaction/initialize' => Http::response(['data' => ['authorization_url' => 'https://x', 'reference' => 'r']]),
            'api.paystack.co/transaction/verify/*' => Http::response(['data' => ['status' => 'success', 'amount' => 100, 'currency' => 'NGN']]),
        ]);

        $this->init()->assertCreated();
        $this->paystackWebhook(['event' => 'charge.success', 'data' => ['id' => 1, 'reference' => Payment::first()->reference]])->assertOk();

        $this->assertSame('failed', Payment::first()->status);
        $this->assertEventNotPublished('payment.succeeded');
        $this->assertEventPublished('payment.failed', fn ($e) => str_contains($e['reason'], 'Amount mismatch'));
    }

    public function test_flutterwave_webhook_needs_the_secret_hash_and_converts_major_units(): void
    {
        config(['payments.gateways.flutterwave.secret_key' => 'FLWSECK_TEST', 'payments.gateways.flutterwave.webhook_hash' => 'hash123']);
        Http::fake([
            'api.flutterwave.com/v3/payments' => Http::response(['data' => ['link' => 'https://x']]),
            'api.flutterwave.com/v3/transactions/verify_by_reference*' => Http::response(['data' => ['status' => 'successful', 'amount' => 30.92, 'currency' => 'GBP', 'id' => 777]]),
        ]);

        $this->init(['country' => 'GB', 'currency' => 'GBP', 'amount_minor' => 3092])->assertCreated()->assertJsonPath('data.gateway', 'flutterwave');
        $body = ['event' => 'charge.completed', 'data' => ['id' => 777, 'tx_ref' => Payment::first()->reference]];

        $this->postJson('/api/payments/webhooks/flutterwave', $body, ['verif-hash' => 'nope'])->assertUnauthorized();
        $this->postJson('/api/payments/webhooks/flutterwave', $body, ['verif-hash' => 'hash123'])->assertOk();

        $this->assertSame(['succeeded', '777'], [Payment::first()->status, Payment::first()->gateway_reference]);
    }

    public function test_buyer_status_check_re_verifies_and_is_private(): void
    {
        $this->useFake();
        $this->init()->assertCreated();
        $payment = Payment::first();
        $payment->update(['fake_outcome' => 'success']);

        $this->actingAsUser(6)->getJson("/api/payments/{$payment->reference}")->assertNotFound();
        $this->actingAsUser(5)->getJson("/api/payments/{$payment->reference}")->assertOk()->assertJsonPath('data.status', 'succeeded');
    }

    public function test_reconcile_finds_payments_whose_webhook_was_lost(): void
    {
        $this->useFake();
        $this->init()->assertCreated();
        Payment::first()->update(['fake_outcome' => 'success']);

        $this->travel(3)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();

        $this->assertSame('succeeded', Payment::first()->status);
    }

    public function test_refunds_are_limited_idempotent_and_carry_vendor_amounts(): void
    {
        $this->useFake();
        $this->init()->assertCreated();
        $payment = Payment::first();
        $refund = fn (array $o = []) => $this->internal()->postJson("/api/internal/payments/{$payment->reference}/refunds", array_merge([
            'sub_order_id' => 511, 'vendor_id' => 4, 'amount_minor' => 1450000, 'vendor_currency' => 'NGN',
            'vendor_amount_minor' => 1358000, 'commission_reversed_minor' => 92000, 'reason' => 'Not delivered',
        ], $o));

        $refund()->assertStatus(409); // not paid yet

        $payment->update(['fake_outcome' => 'success']);
        $this->actingAsUser(5)->getJson("/api/payments/{$payment->reference}")->assertOk();

        $refund(['sub_order_id' => 999, 'amount_minor' => 9999999])->assertUnprocessable();
        $refund()->assertCreated();
        $refund()->assertCreated();

        $this->assertCount(1, $this->publishedEvents('payment.refunded'));
        $event = $this->assertEventPublished('payment.refunded');
        $this->assertSame([1450000, 1358000, 92000, 5, 301], [$event['amount_minor'], $event['vendor_amount_minor'], $event['commission_reversed_minor'], $event['buyer_id'], $event['order_id']]);
        $this->assertSame(1450000, $payment->fresh()->refunded_minor);
    }

    public function test_transfer_through_fake_gateway_succeeds_once_per_payout(): void
    {
        $this->useFake();
        $this->vendorDestination();

        $send = fn () => $this->internal()->postJson('/api/internal/transfers', ['payout_id' => 22, 'vendor_id' => 4, 'amount_minor' => 4900000, 'currency' => 'NGN']);
        $send()->assertCreated()->assertJsonPath('data.status', 'succeeded');
        $send()->assertCreated();

        $this->assertDatabaseCount('transfers', 1);
        $this->assertEventPublished('transfer.succeeded', fn ($e) => $e['payout_id'] === 22);
    }

    public function test_failed_transfer_publishes_failure(): void
    {
        $this->useFake();
        config(['payments.gateways.fake.transfer_outcome' => 'failed']);
        $this->vendorDestination();

        $this->internal()->postJson('/api/internal/transfers', ['payout_id' => 23, 'vendor_id' => 4, 'amount_minor' => 100, 'currency' => 'NGN'])
            ->assertCreated()->assertJsonPath('data.status', 'failed');
        $this->assertEventPublished('transfer.failed', fn ($e) => $e['reason'] === 'Simulated transfer failure');
    }

    public function test_paystack_transfer_pending_then_confirmed_by_reconcile(): void
    {
        $this->usePaystack();
        Http::fake([
            'gateway.test/api/internal/vendors/*/payout-destination' => Http::response(['data' => [
                'vendor_id' => 4, 'country' => 'NG', 'currency' => 'NGN', 'method' => 'bank', 'bank_code' => '058',
                'account_number' => '0123456789', 'account_name' => 'Ada Obi', 'provider' => null, 'business_name' => 'Ada Crafts',
            ]]),
            'api.paystack.co/transferrecipient' => Http::response(['data' => ['recipient_code' => 'RCP_1']]),
            'api.paystack.co/transfer' => Http::response(['data' => ['status' => 'pending', 'transfer_code' => 'TRF_1']]),
            'api.paystack.co/transfer/verify/*' => Http::response(['data' => ['status' => 'success']]),
        ]);

        $this->internal()->postJson('/api/internal/transfers', ['payout_id' => 24, 'vendor_id' => 4, 'amount_minor' => 4900000, 'currency' => 'NGN'])
            ->assertCreated()->assertJsonPath('data.status', 'pending');

        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/transfer') && $r['amount'] === 4900000 && $r['recipient'] === 'RCP_1');

        $this->travel(11)->minutes();
        $this->artisan('payments:reconcile')->assertSuccessful();
        $this->assertSame('succeeded', Transfer::first()->status);
        $this->assertEventPublished('transfer.succeeded');
    }

    public function test_vendor_approval_creates_a_subaccount(): void
    {
        $this->useFake();
        $this->vendorDestination();

        $this->deliverEvent('vendor.approved', ['vendor_id' => 4, 'country' => 'NG']);
        $this->deliverEvent('vendor.approved', ['vendor_id' => 4, 'country' => 'NG']);

        $this->assertSame(['FAKE_SUB_4'], VendorSubaccount::pluck('subaccount_code')->all());
    }
}
