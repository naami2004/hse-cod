<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Auth\LoginDeniedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\AuditLogger;
use App\Services\Auth\GuestPreferenceSync;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class LoginController extends Controller
{
    public function __construct(
        private readonly LoginService $login,
        private readonly GuestPreferenceSync $preferences,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Show the sign-in form.
     */
    public function show(): View
    {
        return view('auth.login');
    }

    /**
     * Authenticate against the local permanent administrator, the guarded dev
     * account or Active Directory. One generic failure message is returned so
     * the form never reveals whether an account exists.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        try {
            $user = $this->login->attempt(
                (string) $request->input('username'),
                (string) $request->input('password'),
                $request,
            );
        } catch (LoginDeniedException $e) {
            // Kept intact for the local file log (existing behaviour).
            Log::warning('Login denied', [
                'reason' => $e->reason,
                'username' => LoginService::normaliseUsername((string) $request->input('username')),
                'ip' => $request->ip(),
            ]);

            // SEC-34 (auth slice): the same refusal as an audit row, which
            // AuditLogger dual-writes to syslog when enabled. Internal
            // record only: the user still sees the one generic message.
            // Best-effort at this edge — a failing audit write must never
            // replace the generic validation failure.
            try {
                $this->audit->log(
                    'auth.login.failed',
                    null,
                    null,
                    null,
                    [
                        'username' => LoginService::normaliseUsername((string) $request->input('username')),
                        'reason' => $e->reason,
                    ],
                    $request,
                );
            } catch (Throwable) {
                // Swallowed: the Log::warning above is the fallback trace.
            }

            throw ValidationException::withMessages([
                'username' => __('auth.failed'),
            ]);
        }

        Auth::login($user, $request->boolean('remember'));

        $request->session()->regenerate();

        // SEC-34 (auth slice): record the successful sign-in after
        // Auth::login (and session regeneration, so the row carries the
        // new session id). Username only: never password material.
        // Best-effort at this edge — the user is already authenticated, so
        // a failing audit write must not turn the login into a 500.
        try {
            $this->audit->log(
                'auth.login.succeeded',
                $user,
                $user,
                null,
                ['username' => $user->username],
                $request,
            );
        } catch (Throwable) {
            // Swallowed: login has already succeeded.
        }

        $this->preferences->sync($user, $request);

        return redirect()->intended(route('home'));
    }
}
