<?php

namespace Tests\Feature;

use App\Mail\ConvieMail;
use App\Models\Notification;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['platform.frontend_url' => 'https://convie.test']);
    }

    private function registerBuyer(int $id = 5): void
    {
        $this->deliverEvent('user.registered', ['user_id' => $id, 'name' => 'Bola', 'email' => "bola{$id}@example.com"]);
    }

    private function approveVendor(): void
    {
        $this->deliverEvent('vendor.approved', ['vendor_id' => 4, 'owner_user_id' => 12, 'business_name' => 'Ada Crafts', 'slug' => 'ada-crafts',
            'country' => 'NG', 'currency' => 'NGN', 'email' => 'shop@adacrafts.ng', 'phone' => '+2348012345678', 'payout_destination_masked' => 'GTBank ••••6789']);
    }

    private function orderPaid(): array
    {
        return ['order_id' => 301, 'number' => 'CNV-7K2Q9X', 'buyer_id' => 5, 'currency' => 'NGN', 'total_minor' => 1450000,
            'sub_orders' => [['sub_order_id' => 511, 'vendor_id' => 4, 'vendor_currency' => 'NGN', 'vendor_net_minor' => 1358000,
                'items' => [['product_id' => 1, 'name' => 'Ankara tote', 'quantity' => 2]]]]];
    }

    public function test_welcome_email_and_in_app_message_on_registration(): void
    {
        $this->registerBuyer();

        Mail::assertSent(ConvieMail::class, fn ($m) => $m->hasTo('bola5@example.com') && $m->title === 'Welcome to Convie, Bola');
        $this->actingAsUser(5)->getJson('/api/notifications')->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('data.0.title', 'Welcome to Convie, Bola');
    }

    public function test_order_paid_sends_receipt_to_buyer_and_new_order_to_each_vendor_once(): void
    {
        $this->registerBuyer();
        $this->approveVendor();
        Mail::fake();

        $this->deliverEvent('order.paid', $this->orderPaid(), 'evt-paid');
        $this->deliverEvent('order.paid', $this->orderPaid(), 'evt-paid');

        Mail::assertSent(ConvieMail::class, 2);
        Mail::assertSent(ConvieMail::class, fn ($m) => $m->hasTo('bola5@example.com') && $m->title === 'Order CNV-7K2Q9X is confirmed'
            && in_array('Total paid: ₦14,500.00', $m->lines, true) && in_array('2 × Ankara tote', $m->lines, true));
        Mail::assertSent(ConvieMail::class, fn ($m) => $m->hasTo('shop@adacrafts.ng') && str_contains(implode(' ', $m->lines), '₦13,580.00'));

        $this->assertDatabaseHas('notifications', ['template' => 'vendor_new_order', 'channel' => 'sms', 'recipient' => '+2348012345678', 'status' => 'sent']);
        $this->actingAsUser(12)->getJson('/api/notifications')->assertJsonFragment(['link' => 'https://convie.test/vendor/orders/511']);
    }

    public function test_vendor_lifecycle_messages_and_ops_alert(): void
    {
        $this->deliverEvent('vendor.applied', ['vendor_id' => 4, 'owner_user_id' => 12, 'business_name' => 'Ada Crafts', 'country' => 'NG',
            'currency' => 'NGN', 'email' => 'shop@adacrafts.ng', 'phone' => '+2348012345678']);

        Mail::assertSent(ConvieMail::class, fn ($m) => $m->hasTo('ops@convie.local') && $m->title === 'New vendor application: Ada Crafts');
        Mail::assertSent(ConvieMail::class, fn ($m) => $m->hasTo('shop@adacrafts.ng') && $m->title === 'We received your vendor application');

        $this->deliverEvent('vendor.rejected', ['vendor_id' => 4, 'owner_user_id' => 12, 'business_name' => 'Ada Crafts', 'reason' => 'BVN mismatch']);
        Mail::assertSent(ConvieMail::class, fn ($m) => in_array('Reason: BVN mismatch', $m->lines, true));
    }

    public function test_only_relevant_cancellations_reach_the_buyer(): void
    {
        $this->registerBuyer();
        Mail::fake();

        $this->deliverEvent('order.cancelled', ['order_id' => 1, 'number' => 'CNV-A', 'buyer_id' => 5, 'reason' => 'buyer_cancelled', 'items' => []]);
        $this->deliverEvent('order.cancelled', ['order_id' => 2, 'number' => 'CNV-B', 'buyer_id' => 5, 'reason' => 'expired', 'items' => []]);

        Mail::assertSent(ConvieMail::class, 1);
        Mail::assertSent(ConvieMail::class, fn ($m) => $m->title === 'Order CNV-B was cancelled');
    }

    public function test_failed_channel_is_recorded_without_losing_the_others_and_retried(): void
    {
        $this->approveVendor();

        $smsUp = false;
        $this->instance(\App\Support\Sms::class, new class($smsUp) extends \App\Support\Sms {
            public function __construct(public bool &$up) {}

            public function send(string $phone, string $text): void
            {
                if (! $this->up) {
                    throw new \RuntimeException('SMS provider down');
                }
            }
        });

        $this->deliverEvent('payout.paid', ['payout_id' => 22, 'vendor_id' => 4, 'amount_minor' => 4900000, 'currency' => 'NGN', 'reference' => 'trf_1']);

        $this->assertDatabaseHas('notifications', ['template' => 'payout_paid', 'channel' => 'sms', 'status' => 'failed', 'attempts' => 1]);
        $this->assertDatabaseHas('notifications', ['template' => 'payout_paid', 'channel' => 'email', 'status' => 'sent']);
        $this->assertDatabaseHas('notifications', ['template' => 'payout_paid', 'channel' => 'in_app', 'status' => 'sent']);
        Mail::assertSent(ConvieMail::class, fn ($m) => $m->title === 'You have been paid ₦49,000.00');

        $smsUp = true;
        $this->travel(3)->minutes();
        $this->artisan('notifications:retry')->assertSuccessful();

        $this->assertDatabaseHas('notifications', ['template' => 'payout_paid', 'channel' => 'sms', 'status' => 'sent', 'attempts' => 2]);
        Mail::assertSent(ConvieMail::class, fn ($m) => $m->title === 'You have been paid ₦49,000.00', 1);
    }

    public function test_internal_send_delivers_code_without_storing_it(): void
    {
        $this->postJson('/api/internal/notifications/send', [])->assertUnauthorized();

        $this->withHeader('X-Service-Key', 'test-key')->postJson('/api/internal/notifications/send', [
            'template' => 'verify_email', 'to' => ['user_id' => 5, 'email' => 'bola@example.com', 'name' => 'Bola'],
            'data' => ['code' => '482913', 'expires_minutes' => 30],
        ])->assertOk();

        Mail::assertSent(ConvieMail::class, fn ($m) => $m->code === '482913' && $m->hasTo('bola@example.com'));
        $row = Notification::first();
        $this->assertStringNotContainsString('482913', json_encode($row->toArray()));
    }

    public function test_sms_uses_termii_when_configured(): void
    {
        config(['notifications.sms.driver' => 'termii', 'notifications.sms.termii.api_key' => 'TL_key']);
        Http::fake(['api.ng.termii.com/*' => Http::response(['message' => 'ok'])]);
        $this->approveVendor();

        Http::assertSent(fn ($r) => $r['to'] === '2348012345678' && str_contains($r['sms'], 'Ada Crafts is approved') && $r['api_key'] === 'TL_key');
    }

    public function test_in_app_notifications_are_private_and_can_be_marked_read(): void
    {
        $this->registerBuyer(5);
        $this->registerBuyer(6);

        $id = $this->actingAsUser(5)->getJson('/api/notifications')->assertJsonCount(1, 'data')->json('data.0.id');
        $this->actingAsUser(6)->postJson("/api/notifications/{$id}/read")->assertNotFound();
        $this->actingAsUser(5)->postJson("/api/notifications/{$id}/read")->assertOk()->assertJsonPath('data.read', true);
        $this->actingAsUser(5)->getJson('/api/notifications')->assertJsonPath('unread', 0);
    }

    public function test_every_template_renders(): void
    {
        $samples = [
            'password_reset' => ['reset_url' => 'https://x', 'expires_minutes' => 60],
            'vendor_reinstated' => ['business_name' => 'A'],
            'vendor_suspended' => ['business_name' => 'A', 'reason' => 'x'],
            'product_moderated' => ['product_id' => 1, 'name' => 'Tote', 'status' => 'rejected', 'reason' => 'Blurry'],
            'order_shipped' => ['order_id' => 1, 'number' => 'CNV-A', 'carrier' => 'GIG', 'tracking_number' => '1'],
            'order_delivered' => ['number' => 'CNV-A', 'auto_confirmed' => true],
            'refund_issued' => ['order_id' => 1, 'number' => 'CNV-A', 'amount_minor' => 100, 'currency' => 'GBP'],
            'payout_failed' => ['amount_minor' => 100, 'currency' => 'KES', 'reason' => 'x'],
        ];

        foreach ($samples as $template => $data) {
            $message = \App\Support\Messages::build($template, $data);
            $this->assertNotEmpty($message['subject'], $template);
            (new ConvieMail($message['subject'], $message['lines'], $message['action']))->render();
        }
    }
}
