@php
    $locale = $locale ?? app()->getLocale();
    $dir = $dir ?? ($locale === 'ar' ? 'rtl' : 'ltr');
    $theme = $theme ?? 'modern';
    $isRtl = $dir === 'rtl';
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}" data-theme="{{ $theme }}">
<head>
    @include('layouts.partials.head', ['isRtl' => $isRtl])
</head>
<body class="hse-body hse-body--public">
<a class="visually-hidden-focusable hse-skip-link" href="#main-content">{{ __('ui.a11y.skip_to_content') }}</a>

<header class="hse-public__header">
    <div class="hse-brand">
        <x-company-logo />
        <span class="hse-brand__text">
            <span class="hse-brand__name">{{ \App\Support\Branding::fullName() }}</span>
            <span class="hse-brand__tagline d-none d-md-block">{{ __('ui.app.tagline') }}</span>
        </span>
    </div>
    <x-locale-switcher :locale="$locale" id="publicLocaleSelect" />
</header>

<main id="main-content" class="hse-public__main" tabindex="-1">
    @yield('content')
</main>

<div class="hse-public__footer">
    <x-footer />
</div>

@stack('modals')
@include('layouts.partials.scripts')
</body>
</html>
