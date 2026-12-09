<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers (spec §4.5, architecture §8.5).
 *
 * shortcut: the CSP allows inline styles and scripts because Blade pages embed
 * Bootstrap/Chart.js initialisation inline; tighten with nonces when the asset
 * pipeline gains a build step.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; ".
            "script-src 'self' 'unsafe-inline'; font-src 'self' data:; object-src 'none'; ".
            "base-uri 'self'; frame-ancestors 'self'"
        );

        return $response;
    }
}
