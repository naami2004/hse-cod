@php
    $currentUser = $currentUser ?? auth()->user();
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
<body class="hse-body hse-body--app">
<a class="visually-hidden-focusable hse-skip-link" href="#main-content">{{ __('ui.a11y.skip_to_content') }}</a>

<x-header :current-user="$currentUser" :locale="$locale" :theme="$theme" />

<div class="hse-shell">
    <x-nav :current-user="$currentUser" :pending-cod-count="$pendingCodCount ?? null" />

    <div class="hse-main">
        <main id="main-content" class="hse-main__content" tabindex="-1">
            <div class="container-fluid px-3 px-lg-4 py-3 py-lg-4">
                @hasSection('page-title')
                    <div class="hse-page-header">
                        <div>
                            <h1 class="hse-page-title">@yield('page-title')</h1>
                            @hasSection('page-subtitle')
                                <p class="hse-page-subtitle mb-0">@yield('page-subtitle')</p>
                            @endif
                        </div>
                        @hasSection('page-actions')
                            <div class="hse-page-actions">@yield('page-actions')</div>
                        @endif
                    </div>
                @endif

                <x-flash />

                @yield('content')
            </div>
        </main>

        <x-footer />
    </div>
</div>

<x-modal id="helpModal" :title="__('ui.help.title')">
    <p>{{ __('ui.help.intro') }}</p>
    <p class="mb-0">{{ __('ui.help.contact') }}</p>
</x-modal>

@stack('modals')
@include('layouts.partials.scripts')
</body>
</html>
