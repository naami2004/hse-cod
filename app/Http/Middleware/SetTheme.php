<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the UI theme (architecture §9.2, spec §10.2):
 * session > authenticated user profile > cookie > configured default.
 */
class SetTheme
{
    public function handle(Request $request, Closure $next): Response
    {
        $theme = $this->resolve($request);

        View::share('theme', $theme);

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $allowed = (array) config('cod.ui.themes');

        $candidates = [
            $request->hasSession() ? $request->session()->get('theme') : null,
            $request->user()?->theme,
            $request->cookie('hse_theme'),
            config('cod.ui.default_theme'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && in_array($candidate, $allowed, true)) {
                return $candidate;
            }
        }

        return 'modern';
    }
}
