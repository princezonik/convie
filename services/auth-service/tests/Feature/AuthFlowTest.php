<?php

namespace Tests\Feature;

use App\Models\User;
use App\Platform\Testing\InteractsWithEvents;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use InteractsWithEvents, RefreshDatabase;

    private array $sent = [];

    private bool $notificationsDown = false;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function (ClientRequest $request) {
            if ($this->notificationsDown) {
                return Http::response('down', 500);
            }

            $this->sent[] = $request->data();

            return Http::response(['message' => 'sent']);
        });
    }

    private function register(string $email = 'ada@example.com'): array
    {
        return $this->postJson('/api/auth/register', [
            'name' => 'Ada',
            'email' => $email,
            'password' => 'secret-pass',
            'password_confirmation' => 'secret-pass',
        ])->assertCreated()->assertJsonMissingPath('user.password')->json();
    }

    private function lastCode(): string
    {
        return collect($this->sent)->where('template', 'verify_email')->last()['data']['code'];
    }

    private function forget(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_register_publishes_event_sends_code_and_returns_buyer_token(): void
    {
        $body = $this->register();

        $this->assertSame(['buyer'], $body['user']['roles']);
        $this->assertFalse($body['user']['email_verified']);
        $this->assertNotEmpty($body['token']);

        $event = $this->assertEventPublished('user.registered');
        $this->assertSame('ada@example.com', $event['email']);
        $this->assertArrayNotHasKey('code', $event, 'Codes must not go on the bus.');

        Http::assertSent(fn (ClientRequest $r) => str_ends_with($r->url(), '/api/internal/notifications/send')
            && $r->hasHeader('X-Service-Key', 'test-key')
            && $r['template'] === 'verify_email'
            && preg_match('/^\d{6}$/', $r['data']['code']));
    }

    public function test_email_verification_with_code(): void
    {
        $token = $this->register()['token'];

        $this->withToken($token)->postJson('/api/auth/email/verify', ['code' => '000000'])
            ->assertUnprocessable()->assertJsonPath('attempts_left', 4);

        $this->withToken($token)->postJson('/api/auth/email/verify', ['code' => $this->lastCode()])
            ->assertOk()->assertJsonPath('user.email_verified', true);
    }

    public function test_verification_code_expires_and_can_be_resent(): void
    {
        $token = $this->register()['token'];
        $old = $this->lastCode();

        $this->travel(31)->minutes();
        $this->withToken($token)->postJson('/api/auth/email/verify', ['code' => $old])->assertUnprocessable();

        $this->withToken($token)->postJson('/api/auth/email/resend')->assertOk();
        $this->withToken($token)->postJson('/api/auth/email/verify', ['code' => $this->lastCode()])->assertOk();
    }

    public function test_register_still_succeeds_when_notification_service_is_down(): void
    {
        $this->notificationsDown = true;

        $this->assertStringContainsString('could not send', $this->register()['message']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_login_me_and_logout(): void
    {
        $this->register();
        $token = $this->postJson('/api/auth/login', ['email' => 'ada@example.com', 'password' => 'secret-pass'])
            ->assertOk()->json('token');

        $this->withToken($token)->getJson('/api/auth/user')->assertOk()->assertJsonPath('user.email', 'ada@example.com');
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->forget();
        $this->withToken($token)->getJson('/api/auth/user')->assertUnauthorized();
    }

    public function test_wrong_password_and_unknown_email_get_the_same_answer(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->postJson('/api/auth/login', ['email' => 'ada@example.com', 'password' => 'nope'])
            ->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
        $this->postJson('/api/auth/login', ['email' => 'nobody@example.com', 'password' => 'nope'])
            ->assertUnauthorized()->assertJsonPath('message', 'Invalid credentials.');
    }

    public function test_login_is_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'nope'])->assertUnauthorized();
        }

        $this->postJson('/api/auth/login', ['email' => 'x@example.com', 'password' => 'nope'])->assertStatus(429);
    }

    public function test_password_reset_flow_signs_out_everywhere(): void
    {
        $token = $this->register()['token'];

        $this->postJson('/api/auth/password/forgot', ['email' => 'nobody@example.com'])->assertOk();
        $this->postJson('/api/auth/password/forgot', ['email' => 'ada@example.com'])->assertOk();

        $reset = collect($this->sent)->where('template', 'password_reset')->sole();
        parse_str(parse_url($reset['data']['reset_url'], PHP_URL_QUERY), $query);

        $this->postJson('/api/auth/password/reset', [
            'email' => 'ada@example.com', 'token' => 'wrong', 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertUnprocessable();

        $this->postJson('/api/auth/password/reset', [
            'email' => 'ada@example.com', 'token' => $query['token'], 'password' => 'new-secret-1', 'password_confirmation' => 'new-secret-1',
        ])->assertOk();

        $this->forget();
        $this->withToken($token)->getJson('/api/auth/user')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['email' => 'ada@example.com', 'password' => 'new-secret-1'])->assertOk();
    }

    public function test_internal_validate_requires_service_key_and_returns_roles(): void
    {
        $token = $this->register()['token'];

        $this->withToken($token)->getJson('/api/internal/auth/validate')
            ->assertUnauthorized()->assertJsonPath('message', 'Unauthorized service.');

        $this->withToken($token)->withHeader('X-Service-Key', 'test-key')->getJson('/api/internal/auth/validate')
            ->assertOk()
            ->assertJsonPath('user.roles', ['buyer'])
            ->assertJsonPath('user.email_verified', false);

        $this->forget();
        $this->withToken('garbage')->withHeader('X-Service-Key', 'test-key')->getJson('/api/internal/auth/validate')
            ->assertUnauthorized()->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_vendor_approval_grants_vendor_owner_role(): void
    {
        $id = $this->register()['user']['id'];

        $this->assertSame('handled', $this->deliverEvent('vendor.approved', ['vendor_id' => 4, 'owner_user_id' => $id], 'evt-1'));
        $this->assertSame('duplicate', $this->deliverEvent('vendor.approved', ['vendor_id' => 4, 'owner_user_id' => $id], 'evt-1'));

        $this->assertSame(['buyer', 'vendor_owner'], User::find($id)->roles);
    }

    public function test_admin_can_change_roles_internally_but_buyer_stays(): void
    {
        $id = $this->register()['user']['id'];

        $this->withHeader('X-Service-Key', 'test-key')
            ->postJson("/api/internal/auth/users/{$id}/roles", ['add' => ['finance'], 'remove' => ['buyer']])
            ->assertOk()->assertJsonPath('data.roles', ['buyer', 'finance']);

        $this->withHeader('X-Service-Key', 'test-key')
            ->postJson("/api/internal/auth/users/{$id}/roles", ['add' => ['superuser']])->assertUnprocessable();
    }

    public function test_grant_role_command(): void
    {
        $this->register();

        $this->artisan('user:grant-role', ['email' => 'ada@example.com', 'role' => 'admin'])->assertSuccessful();
        $this->assertTrue(User::first()->hasRole('admin'));
    }

    public function test_create_user_command(): void
    {
        $this->artisan('user:create', ['email' => 'ops@example.com', 'name' => 'Ops', 'password' => 'secret-pass', '--role' => ['admin'], '--verified' => true])->assertSuccessful();
        $this->artisan('user:create', ['email' => 'ops@example.com', 'name' => 'Ops', 'password' => 'x'])->assertFailed();

        $user = User::first();
        $this->assertSame([['admin', 'buyer'], true], [$user->roles, $user->email_verified]);
    }

    public function test_tokens_expire_when_configured(): void
    {
        config(['sanctum.expiration' => 60]);
        $token = $this->register()['token'];

        $this->travel(61)->minutes();

        $this->withToken($token)->getJson('/api/auth/user')->assertUnauthorized();
    }
}
