<?php

namespace App\Platform;

use App\Platform\Auth\AuthenticateWithAuthService;
use App\Platform\Auth\RequireRole;
use App\Platform\Auth\VerifyInternalService;
use App\Platform\Console\PlatformWork;
use App\Platform\Events\InMemoryTransport;
use App\Platform\Events\RedisStreamTransport;
use App\Platform\Events\Transport;
use App\Platform\Http\RequestId;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Transport::class, function () {
            if (config('events.transport', 'redis') === 'memory') {
                return new InMemoryTransport;
            }

            return new RedisStreamTransport(
                [
                    'host' => config('events.redis.host'),
                    'port' => config('events.redis.port'),
                    'password' => config('events.redis.password'),
                    'database' => config('events.redis.database'),
                ],
                config('events.stream', 'convie:events'),
                config('events.dead_stream', 'convie:events:dead'),
                (int) config('events.max_length', 1_000_000),
            );
        });
    }

    public function boot(Router $router): void
    {
        $router->aliasMiddleware('auth.service', AuthenticateWithAuthService::class);
        $router->aliasMiddleware('role', RequireRole::class);
        $router->aliasMiddleware('internal', VerifyInternalService::class);

        // Global, so every response (API, health check, web) carries the request id.
        $this->app->make(\Illuminate\Contracts\Http\Kernel::class)->pushMiddleware(RequestId::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PlatformWork::class]);
        }
    }
}
