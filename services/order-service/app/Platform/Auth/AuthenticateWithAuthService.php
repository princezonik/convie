<?php

namespace App\Platform\Auth;

use App\Platform\Http\Internal;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validates the bearer token with auth-service and caches the answer briefly,
 * so one page that touches several services costs one validation.
 */
class AuthenticateWithAuthService
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! $token) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $cacheKey = 'auth:token:'.hash('sha256', $token);
        $user = Cache::get($cacheKey);

        if (! $user) {
            try {
                $response = Internal::http()->withToken($token)->get('/api/internal/auth/validate');
            } catch (\Throwable $e) {
                report($e);

                return response()->json(['message' => 'Authentication service unavailable.'], 503);
            }

            if ($response->status() === 401 && $response->json('message') === 'Unauthorized service.') {
                logger()->error('auth-service rejected this service\'s INTERNAL_SERVICE_KEY.');

                return response()->json(['message' => 'Authentication service error.'], 503);
            }

            if ($response->status() === 401) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }

            $user = $response->json('user');

            if (! $response->successful() || ! is_array($user) || ! isset($user['id'])) {
                return response()->json(['message' => 'Authentication service error.'], 503);
            }

            Cache::put($cacheKey, $user, config('platform.auth_cache_seconds', 60));
        }

        $authUser = AuthUser::fromArray($user, $token);

        $request->setUserResolver(fn () => $authUser);
        $request->attributes->set('authenticated_user_id', $authUser->id);
        $request->attributes->set('auth_user', $authUser);

        return $next($request);
    }
}
