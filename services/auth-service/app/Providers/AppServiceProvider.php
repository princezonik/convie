<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // One counter per route and caller. Plain throttle:N,1 shares a single counter across
        // every route for the same IP, so registering could lock a user out of login.
        $limits = [
            'register' => 10,
            'login' => 5,
            'password-forgot' => 5,
            'password-reset' => 10,
            'email-verify' => 10,
            'email-resend' => 3,
        ];

        foreach ($limits as $name => $perMinute) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($perMinute)
                ->by($name.'|'.($request->user()?->id ?? $request->ip())));
        }
    }
}
