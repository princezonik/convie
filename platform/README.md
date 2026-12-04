# Platform

Code every Convie service needs, kept in one place. **Do not edit the copies inside services** —
edit here and run `scripts/sync-platform.sh`, which copies:

| From | To (in every service) |
|---|---|
| `app/Platform/` | `services/<name>/app/Platform/` |
| `database/migrations/` | `services/<name>/database/migrations/` |
| `config/platform.php` | `services/<name>/config/platform.php` |

Each service keeps its own `config/events.php` (its event handlers) and registers
`App\Platform\PlatformServiceProvider` in `bootstrap/providers.php`.

## What it gives a service

| Piece | Use |
|---|---|
| `auth.service` middleware | Validates the bearer token with auth-service (cached 60 s). `$request->user()` returns an `AuthUser`. |
| `role:admin,finance` middleware | Requires any of the listed roles. |
| `internal` middleware | Requires `X-Service-Key`. For `/api/internal/*` routes. |
| `Internal::http()` | HTTP client for another service through the internal gateway. |
| `Events::publish($type, $data)` | Writes an event to the outbox. Call inside the same DB transaction as the change. |
| `config/events.php` handlers | `'order.paid' => [HandlerClass::class]`. Handler: `handle(array $data, array $envelope): void`. |
| `php artisan platform:work` | The worker: relays the outbox, consumes events, runs the scheduler. |
| `InteractsWithEvents` (tests) | `$this->deliverEvent('order.paid', [...])`, `$this->assertEventPublished('vendor.approved')`. |
