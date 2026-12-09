<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Carry the locale/theme chosen before login into the profile (spec §10.2,
 * §10.3). Applied after a successful password sign-in so the profile keeps the
 * pre-login choice. Only an explicit cookie from the switchers overwrites the
 * profile value.
 */
class GuestPreferenceSync
{
    public function sync(User $user, Request $request): void
    {
        $locale = $request->cookie('hse_locale');
        $theme = $request->cookie('hse_theme');

        $dirty = false;

        if (is_string($locale) && in_array($locale, (array) config('cod.ui.locales'), true) && $user->locale !== $locale) {
            $user->locale = $locale;
            $dirty = true;
        }

        if (is_string($theme) && in_array($theme, (array) config('cod.ui.themes'), true) && $user->theme !== $theme) {
            $user->theme = $theme;
            $dirty = true;
        }

        if ($dirty) {
            $user->save();
        }
    }
}
