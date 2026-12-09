<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * Profile management: change password for authenticated users.
 *
 * Local admins can change their own password without involving HSE admins.
 */
class ProfileController extends Controller
{
    /**
     * Show the password change form.
     */
    public function edit(): View
    {
        return view('profile.password');
    }

    /**
     * Update the authenticated user's password.
     */
    public function update(ChangePasswordRequest $request): RedirectResponse
    {
        $user = $request->user();

        // Update password
        $user->forceFill([
            'password' => Hash::make($request->password),
        ])->save();

        return back()->with('status', __('auth.profile.password.updated'));
    }
}
