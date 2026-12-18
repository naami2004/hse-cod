<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Profile management: change password for authenticated local accounts.
 *
 * Local accounts (permanent local administrator, local inspectors: an
 * empty ad_guid, or a local administrator) can change their own password.
 * Directory (AD) accounts authenticate against the directory, so their
 * local password hash is ignored at login (LoginService) and there is no
 * local password to change here: they are refused with a 403, mirroring
 * the abort_unless(..., 403) guard used for password resets in
 * Admin\UserController.
 */
class ProfileController extends Controller
{
    /**
     * Show the password change form.
     */
    public function edit(Request $request): View
    {
        $this->ensureLocalPasswordAccount($request->user());

        return view('profile.password');
    }

    /**
     * Update the authenticated user's password.
     *
     * The current password is verified by ChangePasswordRequest
     * (`current_password` rule); the remember token is rotated and the
     * session regenerated, as after an administrator password reset.
     */
    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        $this->ensureLocalPasswordAccount($user);

        DB::transaction(function () use ($user, $request): void {
            $user->forceFill([
                'password' => Hash::make($request->password),
                'remember_token' => Str::random(40),
            ])->save();

            // Username only: never log password or hash material.
            app(AuditLogger::class)->log(
                'profile.password.changed',
                $user,
                $request->user(),
                null,
                ['username' => $user->username],
                $request,
            );
        });

        $request->session()->regenerate();

        return back()->with('status', __('auth.profile.password.updated'));
    }

    /**
     * Refuse directory accounts: a non-empty ad_guid on a row that is not
     * a local administrator means login ignores the local hash, so a local
     * password change would be meaningless (SEC-31).
     */
    private function ensureLocalPasswordAccount(User $user): void
    {
        abort_unless($user->is_local_admin || empty($user->ad_guid), 403);
    }
}
