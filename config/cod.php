<?php

/*
|--------------------------------------------------------------------------
| COD domain configuration
|--------------------------------------------------------------------------
|
| Numbering pattern, workflow rules and UI enumerations from the build
| contract (architecture §3, §4, §9). Values that an administrator can
| change at runtime live in `app_settings`, not here.
|
*/

return [

    'number' => [
        // Placeholders: {YYYY} year, {SEQ:4} zero-padded sequence.
        'pattern' => 'COD-{YYYY}-{SEQ:4}',
        // Retries after a uniqueness collision (architecture §3.2 step 7).
        'max_attempts' => 3,
    ],

    // Timestamps are stored in UTC and shown in the plant timezone.
    'display_timezone' => 'Africa/Algiers',

    // Maximum length of every free-text narrative field (spec §12).
    'text_max_length' => 300,

    /*
    | COD photo processing: client-side compression first (see the create
    | form), this block is the server-side re-validation/fallback applied to
    | every stored attachment. Values are shared with the browser form.
    */
    'images' => [
        // Detected MIME types accepted on upload (GIF is no longer accepted).
        'accept_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'],
        // Hard upload ceiling before any processing (20 MB).
        'max_upload_bytes' => (int) env('COD_IMAGE_MAX_UPLOAD_BYTES', 20 * 1024 * 1024),
        // Downscale only when the source is larger than this (2 MB) or wider
        // than the maximum long side below.
        'resize_if_over_bytes' => (int) env('COD_IMAGE_RESIZE_OVER_BYTES', 2 * 1024 * 1024),
        // Target size per stored photo (~300 KB); quality is lowered in
        // steps until the target is met.
        'target_bytes' => (int) env('COD_IMAGE_TARGET_BYTES', 300 * 1024),
        // Maximum long side in pixels (never upscaled).
        'max_long_side' => (int) env('COD_IMAGE_MAX_LONG_SIDE', 1600),
        // Resolution floor when downscaling: 800x600 landscape, 600x800 portrait.
        'min_long_side' => 800,
        'min_short_side' => 600,
        // JPEG quality: start, step down by 5, never below the floor.
        'quality' => 80,
        'quality_step' => 5,
        'min_quality' => 70,
    ],

    /*
    | Department link (spec §8.8): a signed, account-less link limited to one
    | COD and to the preventive/curative actions field. Only the hash is
    | stored; the plain token is shown once to the HSE inspector.
    */
    'department_link' => [
        'ttl_days' => 28,
        'token_bytes' => 32,
    ],

    'workflow' => [
        'status_codes' => [
            'lance',
            'en_cours',
            'affectee',
            'cloturee',
            'annulee',
        ],

        // Allowed target statuses per current status (architecture §4.2).
        'transitions' => [
            'lance' => ['en_cours', 'affectee', 'cloturee', 'annulee'],
            'en_cours' => ['affectee', 'cloturee', 'annulee'],
            'affectee' => ['en_cours', 'cloturee', 'annulee'],
            'cloturee' => ['en_cours'],
            'annulee' => [],
        ],

        // Reopening a closed COD is reserved to an explicit admin action.
        'admin_only_transitions' => [
            ['from' => 'cloturee', 'to' => 'en_cours'],
        ],
    ],

    'ui' => [
        'locales' => ['fr', 'en', 'ar'],
        'themes' => ['classic', 'night', 'modern', 'mint', 'dashdark'],
        'default_locale' => 'fr',
        'default_theme' => 'modern',
        'rtl_locales' => ['ar'],
    ],

    // Fallback branding when no `app_settings` row is stored; administrators
    // override both names at runtime (Administration > Settings).
    'branding' => [
        'company_name' => env('COMPANY_NAME', 'Company'),
        'app_name' => env('APP_NAME', 'HSE-COD'),
    ],

    /*
    | Dev-only login shortcut. Inert unless the application environment is
    | `local` AND the explicit flag is on (spec §4.4 / architecture §8.4).
    | No credential is ever committed: password comes from the environment.
    */
    'dev_login' => [
        'enabled' => (bool) env('HSE_DEV_LOGIN_ENABLED', false),
        'username' => env('HSE_DEV_LOGIN_USERNAME', 'dev.inspector'),
        'password' => env('HSE_DEV_LOGIN_PASSWORD'),
        'role' => env('HSE_DEV_LOGIN_ROLE', 'hse_inspector'),
    ],

    /*
    | Local permanent administrator. Created or reset only by an explicit
    | artisan command or seeder, never with a default password.
    */
    'local_admin' => [
        'username' => env('HSE_LOCAL_ADMIN_USERNAME', 'admin'),
        'display_name' => env('HSE_LOCAL_ADMIN_DISPLAY_NAME', 'Administrateur local'),
    ],

    /*
    | First-run setup wizard (portable Docker image). The token comes from
    | SETUP_TOKEN, or from the file the entrypoint persists under
    | storage/app/setup_token.txt when the variable is empty. RESET_SETUP=true
    | re-opens the wizard after completion. SETUP_WIZARD_ENABLED=false (the
    | phpunit default) disables the SetupGate entirely.
    */
    'setup' => [
        'enabled' => filter_var(env('SETUP_WIZARD_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'token' => env('SETUP_TOKEN'),
        'token_file' => env('SETUP_TOKEN_FILE'),
        'allow_reset' => filter_var(env('RESET_SETUP', false), FILTER_VALIDATE_BOOLEAN),
    ],

];
