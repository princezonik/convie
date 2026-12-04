<?php

namespace App\Platform\Auth;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware(['auth.service', 'role:admin,finance']) — any listed role passes.
 */
class RequireRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user instanceof AuthUser) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if (! $user->hasRole(...$roles)) {
            return response()->json(['message' => 'This action needs the '.implode(' or ', $roles).' role.'], 403);
        }

        return $next($request);
    }
}
