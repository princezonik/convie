<?php

namespace Tests\Feature;

use App\Models\Vendor;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private function application(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Ada Crafts',
            'business_type' => 'individual',
            'country' => 'NG',
            'email' => 'shop@adacrafts.ng',
            'phone' => '+2348012345678',
            'address' => '12 Allen Avenue, Ikeja, Lagos',
            'kyc_id_type' => 'bvn',
            'kyc_id_number' => '22123456789',
            'payout_method' => 'bank',
            'payout_bank_code' => '058',
            'payout_bank_name' => 'GTBank',
            'payout_account_number' => '0123456789',
            'payout_account_name' => 'Ada Obi',
        ], $overrides);
    }

    private function internal(): static
    {
        return $this->withHeader('X-Service-Key', 'test-key');
    }

    public function test_user_can_apply_and_secrets_are_encrypted_and_masked(): void
    {
        $response = $this->actingAsUser(12)->postJson('/api/vendors', $this->application())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.currency', 'NGN')
            ->assertJsonPath('data.slug', 'ada-crafts')
            ->assertJsonPath('data.payout_destination', 'GTBank ••••6789')
            ->assertJsonMissingPath('data.kyc_id_number')
            ->assertJsonMissingPath('data.payout_account_number');

        $this->assertStringNotContainsString('22123456789', json_encode($response->json()));

        $raw = \DB::table('vendors')->first();
        $this->assertNotSame('22123456789', $raw->kyc_id_number);
        $this->assertSame('22123456789', Vendor::first()->kyc_id_number);

        $event = $this->assertEventPublished('vendor.applied');
        $this->assertSame(12, $event['owner_user_id']);
        $this->assertArrayNotHasKey('kyc_id_number', $event);
    }

    public function test_application_needs_verified_email_and_is_one_per_user(): void
    {
        $this->actingAsUser(5, ['buyer'], ['email_verified' => false])
            ->postJson('/api/vendors', $this->application())->assertForbidden();

        $this->actingAsUser(6)->postJson('/api/vendors', $this->application())->assertCreated();
        $this->actingAsUser(6)->postJson('/api/vendors', $this->application(['business_name' => 'Two']))->assertStatus(409);
    }

    public function test_kyc_and_payout_rules_follow_the_country(): void
    {
        $this->actingAsUser(1)->postJson('/api/vendors', $this->application(['kyc_id_number' => '123']))
            ->assertUnprocessable()->assertJsonValidationErrors('kyc_id_number');

        $this->actingAsUser(1)->postJson('/api/vendors', $this->application(['payout_method' => 'mobile_money']))
            ->assertUnprocessable()->assertJsonValidationErrors('payout_method');

        $this->actingAsUser(2)->postJson('/api/vendors', $this->application([
            'country' => 'KE', 'kyc_id_type' => 'kra_pin', 'kyc_id_number' => 'A123456789Z',
            'payout_method' => 'mobile_money', 'payout_provider' => 'mpesa', 'payout_bank_code' => null,
            'payout_account_number' => '254712345678', 'phone' => '+254712345678',
        ]))->assertCreated()->assertJsonPath('data.currency', 'KES')->assertJsonPath('data.payout_destination', 'MPESA ••••5678');
    }

    public function test_admin_workflow_publishes_events_and_records_history(): void
    {
        $this->actingAsUser(12)->postJson('/api/vendors', $this->application())->assertCreated();
        $vendor = Vendor::first();

        $this->internal()->postJson("/api/internal/vendors/{$vendor->id}/reject")->assertUnprocessable(); // reason required
        $this->internal()->postJson("/api/internal/vendors/{$vendor->id}/approve", ['actor_id' => 1])
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $approved = $this->assertEventPublished('vendor.approved');
        $this->assertSame('GTBank ••••6789', $approved['payout_destination_masked']);
        $this->assertNotNull($approved['approved_at']);

        $this->internal()->postJson("/api/internal/vendors/{$vendor->id}/approve")->assertStatus(409);
        $this->internal()->postJson("/api/internal/vendors/{$vendor->id}/suspend", ['reason' => 'Fraud check'])->assertOk();
        $this->assertEventPublished('vendor.suspended', fn ($e) => $e['reason'] === 'Fraud check');
        $this->internal()->postJson("/api/internal/vendors/{$vendor->id}/reinstate")->assertOk();
        $this->assertEventPublished('vendor.reinstated');

        $this->internal()->getJson("/api/internal/vendors/{$vendor->id}")
            ->assertOk()->assertJsonCount(4, 'data.status_history');
    }

    public function test_rejected_vendor_can_fix_and_resubmit(): void
    {
        $this->actingAsUser(12)->postJson('/api/vendors', $this->application())->assertCreated();
        $vendor = Vendor::first();
        $this->internal()->postJson("/api/internal/vendors/{$vendor->id}/reject", ['reason' => 'BVN mismatch'])->assertOk();

        $this->actingAsUser(12)->patchJson('/api/vendors/me', ['kyc_id_type' => 'nin', 'kyc_id_number' => '98765432101'])
            ->assertOk()->assertJsonPath('data.status', 'pending');

        $this->assertCount(2, $this->publishedEvents('vendor.applied'));
    }

    public function test_approved_vendor_can_only_change_contact_details(): void
    {
        $this->actingAsUser(12)->postJson('/api/vendors', $this->application())->assertCreated();
        $this->internal()->postJson('/api/internal/vendors/'.Vendor::first()->id.'/approve')->assertOk();

        $this->actingAsUser(12)->patchJson('/api/vendors/me', ['phone' => '+2348099999999'])->assertOk();
        $this->actingAsUser(12)->patchJson('/api/vendors/me', ['payout_account_number' => '9999999999'])->assertUnprocessable();
    }

    public function test_public_store_page_shows_only_approved_vendors(): void
    {
        $this->actingAsUser(12)->postJson('/api/vendors', $this->application())->assertCreated();
        $this->getJson('/api/vendors/ada-crafts')->assertNotFound();

        $this->internal()->postJson('/api/internal/vendors/'.Vendor::first()->id.'/approve')->assertOk();
        $this->getJson('/api/vendors/ada-crafts')->assertOk()
            ->assertJsonPath('data.business_name', 'Ada Crafts')
            ->assertJsonMissingPath('data.email');
    }

    public function test_payout_destination_is_internal_only(): void
    {
        $this->actingAsUser(12)->postJson('/api/vendors', $this->application())->assertCreated();
        $vendor = Vendor::first();

        $this->getJson("/api/internal/vendors/{$vendor->id}/payout-destination")->assertUnauthorized();
        $this->internal()->getJson("/api/internal/vendors/{$vendor->id}/payout-destination")->assertStatus(409);

        $this->internal()->postJson("/api/internal/vendors/{$vendor->id}/approve")->assertOk();
        $this->internal()->getJson("/api/internal/vendors/{$vendor->id}/payout-destination")
            ->assertOk()->assertJsonPath('data.account_number', '0123456789');
    }
}
