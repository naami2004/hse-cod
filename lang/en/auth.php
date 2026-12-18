<?php

return [
    'login' => [
        'meta_title' => 'Sign in',
        'title' => 'Sign in',
        'subtitle' => 'Access your :company :app workspace with your :company account.',
        'account' => ':company account',
        'account_help' => 'Your :company domain identifier.',
        'password' => 'Password',
        'submit' => 'Sign in',
        'submitting' => 'Signing in…',
        'error_title' => 'Sign-in failed',
        'anonymous_title' => 'Report without an account',
        'anonymous_text' => 'Report an HSE observation anonymously. No identity is stored.',
        'anonymous_cta' => 'Report anonymously',
        'brand_title' => 'Hazard observation card',
        'brand_text' => 'Report, track and close HSE observations across :company sites.',
        'slogan' => "Safety is everyone's business! Together towards ZERO ACCIDENT",
        'notice' => 'Access is restricted to authorised :company accounts. Sign-in is secure and logged.',
    ],

    'logout' => [
        'success' => 'You have been signed out.',
    ],

    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',
    'blocked' => 'Your account is blocked. Contact the administrator.',
    'no_role' => 'Your account has no authorised role in this application.',

    'profile' => [
        'title' => 'User Profile',
        'password' => [
            'subtitle' => 'Change your login password.',
            'heading' => 'Change Password',
            'current' => 'Current password',
            'new' => 'New password',
            'confirm' => 'Confirm new password',
            'min_hint' => 'Minimum 12 characters.',
            'save' => 'Save',
            'current_invalid' => 'The current password is incorrect.',
            'updated' => 'Your password has been updated successfully.',
        ],
    ],
];
