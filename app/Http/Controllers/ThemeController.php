<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Switch the UI theme (spec §10.2): validated list, 1 year cookie, persisted on
 * the user profile when authenticated.
 */
class ThemeController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme' => ['required', 'string', Rule::in((array) config('cod.ui.themes'))],
        ]);

        $theme = $validated['theme'];

        $request->session()->put('theme', $theme);

        if ($user = $request->user()) {
            $user->forceFill(['theme' => $theme])->save();
        }

        return back()->withCookie(cookie('hse_theme', $theme, 60 * 24 * 365));
    }
}
