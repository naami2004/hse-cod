@props([
    'currentUser' => null,
    'locale' => null,
    'theme' => 'modern',
])

@php
    $locale = $locale ?? app()->getLocale();
    $role = $currentUser->role ?? null;
    $role = $role instanceof \BackedEnum ? $role->value : $role;
    $roleLabel = in_array($role, ['user', 'hse_inspector', 'admin'], true)
        ? __('ui.header.role_' . $role)
        : __('ui.header.guest');
    $name = $currentUser->display_name ?? $currentUser->username ?? __('ui.header.guest');
    $initials = mb_strtoupper(
        collect(preg_split('/\s+/u', trim((string) $name)))
            ->filter()
            ->take(2)
            ->map(fn ($part) => mb_substr($part, 0, 1))
            ->implode('')
    );

    $homeUrl = \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/');
    $logoutUrl = \Illuminate\Support\Facades\Route::has('logout') ? route('logout') : url('/logout');
    $anonymousUrl = \Illuminate\Support\Facades\Route::has('cods.create') ? route('cods.create', ['anonymous' => 1]) : url('/cods/create?anonymous=1');
@endphp

<header class="hse-header">
    <div class="hse-header__start">
        <button class="btn hse-icon-btn d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#appSidebar"
            aria-controls="appSidebar" aria-expanded="false" aria-label="{{ __('ui.nav.toggle') }}">
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <a class="hse-brand" href="{{ $homeUrl }}">
            <x-company-logo />
            <span class="hse-brand__text">
                <span class="hse-brand__name">{{ \App\Support\Branding::fullName() }}</span>
                <span class="hse-brand__tagline d-none d-md-block">{{ __('ui.app.tagline') }}</span>
            </span>
        </a>
    </div>

    <div class="hse-header__end">
        <a class="btn hse-icon-btn hse-anon-btn d-none d-sm-inline-flex" href="{{ $anonymousUrl }}" aria-label="{{ __('auth.login.anonymous_cta') }}" title="{{ __('auth.login.anonymous_cta') }}">
            <i class="bi bi-incognito" aria-hidden="true"></i>
            <span class="hse-anon-btn__label d-none d-xl-inline">{{ __('auth.login.anonymous_cta') }}</span>
        </a>

        <x-locale-switcher :locale="$locale" />

        <x-theme-switcher :theme="$theme" />

        @if ($currentUser)
            <div class="dropdown">
                <button class="btn hse-user-btn dropdown-toggle" type="button" id="userMenu" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="hse-avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="hse-user-btn__text d-none d-md-flex">
                        <span class="hse-user-btn__name">{{ $name }}</span>
                        <span class="hse-user-btn__role">{{ $roleLabel }}</span>
                    </span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userMenu">
                    <li class="px-3 py-2">
                        <div class="fw-semibold">{{ $name }}</div>
                        <div class="small text-body-secondary">{{ $roleLabel }}</div>
                        @if ($currentUser->email ?? false)
                            <div class="small text-body-secondary text-break">{{ $currentUser->email }}</div>
                        @endif
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    @if ($currentUser->is_local_admin || empty($currentUser->ad_guid))
                        <li>
                            <a class="dropdown-item" href="{{ \Illuminate\Support\Facades\Route::has('profile.password.edit') ? route('profile.password.edit') : url('/profile/password') }}">
                                <i class="bi bi-person-gear me-2" aria-hidden="true"></i>{{ __('ui.header.profile') }}
                            </a>
                        </li>
                    @endif
                    <li>
                        <form method="POST" action="{{ $logoutUrl }}">
                            @csrf
                            <button type="submit" class="dropdown-item">
                                <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>{{ __('ui.header.logout') }}
                            </button>
                        </form>
                    </li>
                </ul>
            </div>
        @endif
    </div>
</header>
