<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private function admin(): static
    {
        return $this->actingAsUser(1, ['buyer', 'admin']);
    }

    public function test_only_admins_get_in(): void
    {
        $this->actingAsUser(2, ['buyer', 'finance'])->getJson('/api/admin/vendors')->assertForbidden();
    }

    public function test_reads_pass_through_from_owning_services(): void
    {
        Http::fake(['gateway.test/api/internal/vendors*' => Http::response(['data' => [['id' => 4, 'status' => 'pending']], 'total' => 1])]);

        $this->admin()->getJson('/api/admin/vendors?status=pending')->assertOk()->assertJsonPath('total', 1);
        Http::assertSent(fn (ClientRequest $r) => str_contains($r->url(), 'status=pending') && $r->hasHeader('X-Service-Key', 'test-key'));
    }

    public function test_approving_a_vendor_is_forwarded_with_the_actor_and_audited(): void
    {
        Http::fake(['gateway.test/api/internal/vendors/4/approve' => Http::response(['data' => ['id' => 4, 'status' => 'approved']])]);

        $this->admin()->postJson('/api/admin/vendors/4/approve')->assertOk()->assertJsonPath('data.status', 'approved');

        Http::assertSent(fn (ClientRequest $r) => $r['actor_id'] === 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'vendor.approve', 'target_id' => '4', 'actor_email' => 'user1@example.com', 'outcome' => 'succeeded']);
    }

    public function test_money_and_status_actions_require_a_reason(): void
    {
        Http::fake();

        $this->admin()->postJson('/api/admin/vendors/4/suspend')->assertUnprocessable();
        $this->admin()->postJson('/api/admin/orders/1/sub-orders/2/refund')->assertUnprocessable();
        $this->admin()->postJson('/api/admin/payouts/vendors/4/hold')->assertUnprocessable();

        Http::assertNothingSent();
        $this->assertSame(0, AuditLog::count());
    }

    public function test_downstream_conflicts_pass_through_and_failures_are_audited(): void
    {
        Http::fake([
            'gateway.test/api/internal/orders/1/sub-orders/2/refund' => Http::response(['message' => 'A refunded sub-order cannot be refunded.'], 409),
            'gateway.test/api/internal/payouts/*' => Http::response('boom', 500),
        ]);

        $this->admin()->postJson('/api/admin/orders/1/sub-orders/2/refund', ['reason' => 'Damaged'])
            ->assertStatus(409)->assertJsonPath('message', 'A refunded sub-order cannot be refunded.');
        $this->admin()->postJson('/api/admin/payouts/vendors/4/hold', ['reason' => 'Chargebacks'])->assertStatus(502);

        $this->assertSame(['failed', 'failed'], AuditLog::orderBy('id')->pluck('outcome')->all());
        $this->admin()->getJson('/api/admin/audit-log?target_type=sub_order')->assertJsonPath('total', 1)->assertJsonPath('data.0.reason', 'Damaged');
    }

    public function test_product_moderation_maps_to_product_service(): void
    {
        Http::fake(['gateway.test/api/internal/products/9/moderate' => Http::response(['data' => ['id' => 9, 'status' => 'rejected']])]);

        $this->admin()->postJson('/api/admin/products/9/reject', ['reason' => 'Counterfeit'])->assertOk();
        Http::assertSent(fn (ClientRequest $r) => $r['status'] === 'rejected' && $r['reason'] === 'Counterfeit');
    }

    public function test_admin_cannot_remove_own_admin_role(): void
    {
        $this->admin()->postJson('/api/admin/users/1/roles', ['remove' => ['admin'], 'reason' => 'oops'])->assertUnprocessable();
    }

    public function test_unreachable_service_is_502(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('down'));

        $this->admin()->getJson('/api/admin/orders/CNV-ABC123')->assertStatus(502);
    }
}
