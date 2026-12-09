<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level role guard, used as `role:admin` or `role:hse_inspector,admin`.
 * Administration routes must also send `role:admin` row content server-side.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        if (! $user->hasRole(...$roles)) {
            abort(403);
        }

        return $next($request);
    }
}
