<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\SetupGate;
use App\Http\Middleware\SetTheme;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'locale' => SetLocale::class,
            'theme' => SetTheme::class,
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
        ]);

        // Theme resolution and security headers apply to every web response.
        $middleware->web(append: [
            SetTheme::class,
            SecurityHeaders::class,
            SetupGate::class,
        ]);

        // Run the setup gate before authentication so first-run visitors are
        // sent straight to the wizard instead of via the login redirect.
        // (prependToPriorityList keeps Laravel's default priority list intact;
        // calling priority([...]) would REPLACE it and break ordering. The
        // default list contains the AuthenticatesRequests *interface*, which
        // is what the Authenticate middleware matches via its interfaces.)
        $middleware->prependToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            SetupGate::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
