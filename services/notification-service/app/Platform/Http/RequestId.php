<?php

namespace App\Platform\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps one X-Request-Id across nginx, every service and every log line.
 */
class RequestId
{
    private static ?string $current = null;

    public static function current(): string
    {
        return self::$current ??= (string) Str::uuid();
    }

    public static function set(?string $id): void
    {
        self::$current = $id;
    }

    public function handle(Request $request, Closure $next): Response
    {
        self::set($request->header('X-Request-Id') ?: (string) Str::uuid());

        Log::withContext(['request_id' => self::current(), 'service' => config('platform.service')]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', self::current());

        return $response;
    }
}
