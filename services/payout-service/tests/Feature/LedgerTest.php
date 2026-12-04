<?php

namespace Tests\Feature;

use App\Models\Payout;
use App\Platform\Testing\InteractsWithEvents;
use App\Support\Ledger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private const VENDOR = 4;
    private const OWNER = 12;

    private array $transfers = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['gateway.test/api/internal/transfers' => function (ClientRequest $r) {
            $this->transfers[] = $r->data();

            return Http::response(['data' => ['reference' => 'trf_'.$r['payout_id'], 'status' => 'pending']], 201);
        }]);

        $this->approve(now()->subDays(120));
    }

    private function approve($approvedAt): void
    {
        $this->deliverEvent('vendor.approved', ['vendor_id' => self::VENDOR, 'owner_user_id' => self::OWNER, 'business_name' => 'Ada Crafts',
            'currency' => 'NGN', 'approved_at' => $approvedAt->toIso8601ZuluString()]);
    }

    private function sub(int $id, array $o = []): array
    {
        return array_merge(['sub_order_id' => $id, 'vendor_id' => self::VENDOR, 'vendor_currency' => 'NGN', 'items' => [],
            'subtotal_minor' => 1150000, 'shipping_minor' => 300000, 'commission_minor' => 92000, 'vendor_net_minor' => 1358000,
            'charged_total_minor' => 1450000, 'fx_rate' => '1', 'fx_spread' => '0'], $o);
    }

    private function orderPaid(array $subs, string $currency = 'NGN'): void
    {
        $this->deliverEvent('order.paid', ['order_id' => 1, 'number' => 'CNV-TEST01', 'buyer_id' => 5, 'currency' => $currency,
            'total_minor' => array_sum(array_column($subs, 'charged_total_minor')), 'paid_at' => now()->toIso8601ZuluString(), 'sub_orders' => $subs]);
    }

    private function delivered(int $sub): void
    {
        $this->deliverEvent('order.delivered', ['order_id' => 1, 'sub_order_id' => $sub, 'buyer_id' => 5, 'vendor_id' => self::VENDOR,
            'delivered_at' => now()->toIso8601ZuluString(), 'auto_confirmed' => false, 'product_ids' => [1]]);
    }

    private function balance(string $bucket): int
    {
        return app(Ledger::class)->creditBalance(Ledger::vendor(self::VENDOR, $bucket, 'NGN'));
    }

    private function assertBalanced(): array
    {
        $tb = $this->actingAsUser(1, ['finance'])->getJson('/api/finance/trial-balance')->assertOk()->json('data');

        foreach ($tb['totals'] as $currency => $total) {
            $this->assertTrue($total['balanced'], "Ledger out of balance in {$currency}");
        }

        return collect($tb['accounts'])->keyBy('code')->all();
    }

    public function test_capture_hold_release_payout_happy_path(): void
    {
        $this->orderPaid([$this->sub(511)]);
        $this->orderPaid([$this->sub(511)]); // replayed event: no double posting

        $this->assertSame([1358000, 0], [$this->balance('pending'), $this->balance('available')]);
        $accounts = $this->assertBalanced();
        $this->assertSame(1450000, $accounts['clearing:NGN']['balance_minor']);
        $this->assertSame(-92000, $accounts['revenue:commission:NGN']['balance_minor']);

        $this->artisan('payouts:release');
        $this->assertSame(1358000, $this->balance('pending'), 'Not delivered yet: still pending');

        $this->delivered(511);
        $this->travel(6)->days();
        $this->artisan('payouts:release');
        $this->assertSame(1358000, $this->balance('pending'), 'Hold is 7 days');

        $this->travel(2)->days();
        $this->artisan('payouts:release');
        $this->assertSame([0, 1358000], [$this->balance('pending'), $this->balance('available')]);

        $this->artisan('payouts:run')->assertSuccessful();
        $this->assertSame([0, 1358000], [$this->balance('available'), $this->balance('in_transit')]);
        $this->assertSame(['payout_id' => Payout::first()->id, 'vendor_id' => 4, 'amount_minor' => 1358000, 'currency' => 'NGN'], $this->transfers[0]);

        $this->deliverEvent('transfer.succeeded', ['reference' => 'trf_1', 'payout_id' => Payout::first()->id]);
        $this->assertSame([0, 'paid'], [$this->balance('in_transit'), Payout::first()->status]);
        $this->assertEventPublished('payout.paid', fn ($e) => $e['amount_minor'] === 1358000);

        $accounts = $this->assertBalanced();
        $this->assertSame(1450000 - 1358000, $accounts['clearing:NGN']['balance_minor'], 'What is left at the gateway is commission plus fee float');
    }

    public function test_new_vendors_wait_fourteen_days(): void
    {
        $this->approve(now()->subDays(10));
        $this->orderPaid([$this->sub(511)]);
        $this->delivered(511);

        $this->travel(8)->days();
        $this->artisan('payouts:release');
        $this->assertSame(0, $this->balance('available'));

        $this->travel(7)->days();
        $this->artisan('payouts:release');
        $this->assertSame(1358000, $this->balance('available'));
    }

    public function test_cross_currency_capture_balances_each_currency_through_fx(): void
    {
        $this->orderPaid([$this->sub(600, ['charged_total_minor' => 790])], 'GBP');

        $accounts = $this->assertBalanced();
        $this->assertSame(790, $accounts['clearing:GBP']['balance_minor']);
        $this->assertSame(-790, $accounts['fx:GBP']['balance_minor']);
        $this->assertSame(1450000, $accounts['fx:NGN']['balance_minor']);
        $this->assertSame(1358000, $this->balance('pending'));
    }

    public function test_refund_before_release_reverses_pending_and_commission(): void
    {
        $this->orderPaid([$this->sub(511)]);
        $this->deliverEvent('payment.refunded', ['refund_id' => 1, 'reference' => 'pay_x', 'order_id' => 1, 'sub_order_id' => 511, 'buyer_id' => 5,
            'vendor_id' => self::VENDOR, 'amount_minor' => 1450000, 'currency' => 'NGN', 'vendor_currency' => 'NGN',
            'vendor_amount_minor' => 1358000, 'commission_reversed_minor' => 92000, 'reason' => 'Not delivered']);

        $this->assertSame(0, $this->balance('pending'));
        $accounts = $this->assertBalanced();
        $this->assertSame(0, $accounts['clearing:NGN']['balance_minor']);
        $this->assertSame(0, $accounts['revenue:commission:NGN']['balance_minor']);

        $this->delivered(511);
        $this->travel(8)->days();
        $this->artisan('payouts:release');
        $this->assertSame(0, $this->balance('available'), 'Nothing left to release');
    }

    public function test_refund_after_release_comes_out_of_available(): void
    {
        $this->orderPaid([$this->sub(511)]);
        $this->delivered(511);
        $this->travel(8)->days();
        $this->artisan('payouts:release');

        $this->deliverEvent('payment.refunded', ['refund_id' => 2, 'reference' => 'pay_x', 'order_id' => 1, 'sub_order_id' => 511, 'buyer_id' => 5,
            'vendor_id' => self::VENDOR, 'amount_minor' => 1450000, 'currency' => 'NGN', 'vendor_currency' => 'NGN',
            'vendor_amount_minor' => 1358000, 'commission_reversed_minor' => 92000, 'reason' => 'Damaged']);

        $this->assertSame(0, $this->balance('available'));
        $this->assertBalanced();
    }

    public function test_failed_transfer_returns_money_to_available(): void
    {
        $this->orderPaid([$this->sub(511)]);
        $this->delivered(511);
        $this->travel(8)->days();
        $this->artisan('payouts:release');
        $this->artisan('payouts:run');

        $this->deliverEvent('transfer.failed', ['reference' => 'trf_1', 'payout_id' => Payout::first()->id, 'reason' => 'Account closed']);

        $this->assertSame([1358000, 0, 'failed'], [$this->balance('available'), $this->balance('in_transit'), Payout::first()->status]);
        $this->assertEventPublished('payout.failed', fn ($e) => $e['reason'] === 'Account closed');
        $this->assertBalanced();
    }

    public function test_held_suspended_and_below_minimum_vendors_are_not_paid(): void
    {
        $this->orderPaid([$this->sub(511, ['subtotal_minor' => 100000, 'shipping_minor' => 0, 'commission_minor' => 8000, 'vendor_net_minor' => 92000, 'charged_total_minor' => 100000])]);
        $this->delivered(511);
        $this->travel(8)->days();
        $this->artisan('payouts:release');
        $this->artisan('payouts:run');
        $this->assertSame(0, Payout::count(), '₦920 is below the ₦5,000 minimum');

        $this->orderPaid([$this->sub(512)]);
        $this->delivered(512);
        $this->travel(8)->days();
        $this->artisan('payouts:release');

        $this->withHeader('X-Service-Key', 'test-key')->postJson('/api/internal/payouts/vendors/4/hold', ['reason' => 'Chargeback review'])->assertOk();
        $this->artisan('payouts:run');
        $this->assertSame(0, Payout::count());
        $this->actingAsUser(self::OWNER, ['vendor_owner'])->getJson('/api/payouts/balance')->assertJsonPath('data.on_hold', true)->assertJsonPath('data.hold_reason', 'Chargeback review');

        $this->withHeader('X-Service-Key', 'test-key')->deleteJson('/api/internal/payouts/vendors/4/hold')->assertOk();
        $this->deliverEvent('vendor.suspended', ['vendor_id' => self::VENDOR, 'reason' => 'x']);
        $this->artisan('payouts:run');
        $this->assertSame(0, Payout::count());

        $this->deliverEvent('vendor.reinstated', ['vendor_id' => self::VENDOR]);
        $this->actingAsUser(1, ['admin'])->postJson('/api/finance/payout-runs')->assertOk()->assertJsonPath('message', 'Started 1 payouts.');
        $this->assertSame(92000 + 1358000, Payout::first()->amount_minor);
    }

    public function test_vendor_balance_and_statement(): void
    {
        $this->orderPaid([$this->sub(511)]);

        $this->actingAsUser(self::OWNER, ['vendor_owner'])->getJson('/api/payouts/balance')
            ->assertOk()->assertJsonPath('data.pending_minor', 1358000)->assertJsonPath('data.awaiting_delivery_minor', 1358000);
        $this->actingAsUser(99, ['vendor_owner'])->getJson('/api/payouts/balance')->assertForbidden();
        $this->actingAsUser(self::OWNER, ['buyer'])->getJson('/api/payouts/balance')->assertForbidden();

        $csv = $this->actingAsUser(self::OWNER, ['vendor_owner'])->get('/api/payouts/statement')->assertOk()->streamedContent();
        $this->assertStringContainsString('capture,"Order CNV-TEST01 sub-order 511",pending,13580.00,0.00,NGN', $csv);
    }

    public function test_finance_endpoints_need_finance_or_admin(): void
    {
        $this->actingAsUser(1, ['buyer'])->getJson('/api/finance/trial-balance')->assertForbidden();
        $this->actingAsUser(1, ['admin'])->getJson('/api/finance/journal')->assertOk();
    }

    public function test_ledger_refuses_unbalanced_entries(): void
    {
        $this->expectException(\LogicException::class);

        app(Ledger::class)->post('bad', 'test', 'Unbalanced', [['clearing:NGN', 'NGN', 100, 0], ['revenue:commission:NGN', 'NGN', 0, 99]]);
    }
}
