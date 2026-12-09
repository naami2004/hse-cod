<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the UI locale (architecture §9.2):
 * session > authenticated user profile > cookie > config locale.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolve($request);

        App::setLocale($locale);

        View::share('locale', $locale);
        View::share('dir', in_array($locale, (array) config('cod.ui.rtl_locales'), true) ? 'rtl' : 'ltr');

        return $next($request);
    }

    private function resolve(Request $request): string
    {
        $allowed = (array) config('cod.ui.locales');

        $candidates = [
            $request->hasSession() ? $request->session()->get('locale') : null,
            $request->user()?->locale,
            $request->cookie('hse_locale'),
            config('app.locale'),
            config('cod.ui.default_locale'),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && in_array($candidate, $allowed, true)) {
                return $candidate;
            }
        }

        return 'fr';
    }
}
