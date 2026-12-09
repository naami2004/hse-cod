<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\Auth\LoginDeniedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\Auth\GuestPreferenceSync;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly LoginService $login,
        private readonly GuestPreferenceSync $preferences,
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
            Log::warning('Login denied', [
                'reason' => $e->reason,
                'username' => LoginService::normaliseUsername((string) $request->input('username')),
                'ip' => $request->ip(),
            ]);

            throw ValidationException::withMessages([
                'username' => __('auth.failed'),
            ]);
        }

        Auth::login($user, $request->boolean('remember'));

        $request->session()->regenerate();

        $this->preferences->sync($user, $request);

        return redirect()->intended(route('home'));
    }
}
