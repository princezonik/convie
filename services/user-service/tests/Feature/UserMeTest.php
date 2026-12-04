<?php

namespace Tests\Feature;

use App\Models\UserProfile;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UserMeTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    public function test_profile_is_created_from_the_registration_event(): void
    {
        $this->deliverEvent('user.registered', ['user_id' => 42, 'name' => 'Ada Obi', 'email' => 'ada@example.com']);

        $this->actingAsUser(42)->getJson('/api/users/me')->assertOk()->assertJsonPath('name', 'Ada Obi');
        $this->assertDatabaseCount('user_profiles', 1);
    }

    public function test_profile_exists_even_if_the_event_has_not_arrived(): void
    {
        $this->actingAsUser(7)->getJson('/api/users/me')->assertOk()->assertJsonPath('id', 7)->assertJsonPath('name', 'User 7');
    }

    public function test_user_can_update_profile(): void
    {
        $this->actingAsUser(7)->patchJson('/api/users/me', ['phone' => '+2348012345678', 'bio' => 'Hi'])
            ->assertOk()->assertJsonPath('phone', '+2348012345678');

        $this->actingAsUser(7)->patchJson('/api/users/me', ['phone' => '0801'])->assertUnprocessable();
    }

    // The platform auth middleware, exercised against a faked auth-service.

    public function test_requires_a_token(): void
    {
        Http::fake();

        $this->getJson('/api/users/me')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_validates_through_auth_service_and_caches_the_answer(): void
    {
        Http::fake(['gateway.test/api/internal/auth/validate' => Http::response([
            'authenticated' => true, 'user' => ['id' => 9, 'name' => 'Bola', 'email' => 'b@example.com', 'roles' => ['buyer'], 'email_verified' => true],
        ])]);

        $this->withToken('real-token')->getJson('/api/users/me')->assertOk()->assertJsonPath('id', 9);
        $this->withToken('real-token')->getJson('/api/users/me')->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (ClientRequest $r) => $r->hasHeader('X-Service-Key', 'test-key')
            && $r->hasHeader('Authorization', 'Bearer real-token')
            && $r->hasHeader('X-Request-Id'));
    }

    public function test_invalid_token_is_401_but_bad_service_key_or_outage_is_503(): void
    {
        Http::fake(['gateway.test/*' => Http::sequence()
            ->push(['message' => 'Unauthenticated.'], 401)
            ->push(['message' => 'Unauthorized service.'], 401)]);

        $this->withToken('t1')->getJson('/api/users/me')->assertUnauthorized();
        $this->withToken('t2')->getJson('/api/users/me')->assertStatus(503);
    }

    public function test_auth_service_down_is_503(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));

        $this->withToken('t')->getJson('/api/users/me')->assertStatus(503);
    }

    public function test_responses_carry_a_request_id(): void
    {
        $this->actingAsUser(1)->withHeader('X-Request-Id', 'abc-123')->getJson('/api/users/me')
            ->assertHeader('X-Request-Id', 'abc-123');
    }
}
