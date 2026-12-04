<?php

namespace App\Platform\Auth;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards /api/internal/* routes: the caller must present the shared service key.
 */
class VerifyInternalService
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('platform.internal_service_key');
        $given = (string) $request->header('X-Service-Key');

        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['message' => 'Unauthorized service.'], 401);
        }

        return $next($request);
    }
}
