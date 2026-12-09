@php
    $locale = $locale ?? app()->getLocale();
    $dir = $dir ?? ($locale === 'ar' ? 'rtl' : 'ltr');
    $theme = $theme ?? 'modern';
    $isRtl = $dir === 'rtl';
    $homeUrl = \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}" data-theme="{{ $theme }}">
<head>
    @include('layouts.partials.head', ['isRtl' => $isRtl])
</head>
<body class="hse-body hse-body--guest">
<a class="visually-hidden-focusable hse-skip-link" href="#main-content">{{ __('ui.a11y.skip_to_content') }}</a>

<div class="hse-guest">
    <header class="hse-guest__topbar">
        <a class="hse-brand" href="{{ $homeUrl }}">
            <x-company-logo />
            <span class="hse-brand__text">
                <span class="hse-brand__name">{{ \App\Support\Branding::fullName() }}</span>
                <span class="hse-brand__tagline d-none d-md-block">{{ __('ui.app.tagline') }}</span>
            </span>
        </a>

        <div class="hse-guest__actions">
            <x-locale-switcher :locale="$locale" id="guestLocaleSelect" />
            <x-theme-switcher :theme="$theme" />
        </div>
    </header>

    <main id="main-content" class="hse-guest__main" tabindex="-1">
        @yield('content')
    </main>

    <div class="hse-guest__footer">
        <x-footer />
    </div>
</div>

@stack('modals')
@include('layouts.partials.scripts')
</body>
</html>
