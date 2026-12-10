<?php

namespace App\Http\Middleware;

use App\Services\Setup\SetupService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * First-run gate (portable Docker image): until setup is complete, every
 * route except the wizard itself, static assets and the /up health check
 * redirects to the wizard. Disabled when cod.setup.enabled is false (the
 * phpunit default), so the pre-existing suite keeps running untouched.
 */
class SetupGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('cod.setup.enabled', true)) {
            return $next($request);
        }

        $routeName = $request->route()?->getName();

        if (is_string($routeName) && str_starts_with($routeName, 'setup.')) {
            return $next($request);
        }

        if ($request->is('up', 'vendor/*', 'images/*', 'build/*', 'css/*', 'js/*', 'favicon*')) {
            return $next($request);
        }

        $setup = app(SetupService::class);

        if (! $setup->isCompleted()) {
            return redirect()->route('setup.index');
        }

        return $next($request);
    }
}
