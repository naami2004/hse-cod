@props([
    'currentUser' => null,
    'pendingCodCount' => null,
])

@php
    $link = fn (string $name, string $fallback) => \Illuminate\Support\Facades\Route::has($name) ? route($name) : url($fallback);
    $role = $currentUser->role ?? null;
    $isAdmin = ($role instanceof \BackedEnum ? $role->value : $role) === 'admin';

    $items = [
        [
            'key' => 'home',
            'label' => __('ui.nav.home'),
            'href' => $link('home', '/'),
            'icon' => 'house-door',
            'active' => request()->routeIs('home'),
        ],
        [
            'key' => 'new_cod',
            'label' => __('ui.nav.new_cod'),
            'href' => $link('cods.create', '/cods/create'),
            'icon' => 'plus-circle',
            'active' => request()->routeIs('cods.create', 'cods.submitted'),
        ],
        [
            'key' => 'search_cod',
            'label' => __('ui.nav.search_cod'),
            'href' => $link('cods.index', '/cods'),
            'icon' => 'search',
            'active' => request()->routeIs('cods.index', 'cods.show', 'cods.edit', 'cods.search'),
            'badge' => $pendingCodCount,
        ],
        [
            'key' => 'laureates',
            'label' => __('ui.nav.laureates'),
            'href' => $link('laureates.index', '/laureates'),
            'icon' => 'trophy',
            'active' => request()->routeIs('laureates.*'),
        ],
    ];

    if ($isAdmin) {
        $items[] = [
            'key' => 'administration',
            'label' => __('ui.nav.administration'),
            'href' => $link('admin.dashboard', '/admin'),
            'icon' => 'gear',
            'active' => request()->routeIs('admin.*'),
        ];
    }
@endphp

<aside id="appSidebar" class="offcanvas-lg offcanvas-start hse-sidebar" tabindex="-1" aria-labelledby="appSidebarLabel">
    <div class="offcanvas-header hse-sidebar__header d-lg-none">
        <h2 class="offcanvas-title h5 mb-0" id="appSidebarLabel">{{ __('ui.nav.main') }}</h2>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="{{ __('ui.nav.close') }}"></button>
    </div>

    <nav class="hse-sidebar__nav" aria-label="{{ __('ui.nav.main') }}">
        <ul class="nav flex-column">
            @foreach ($items as $item)
                <li class="nav-item">
                    <a class="nav-link hse-nav-link @if ($item['active']) active @endif" href="{{ $item['href'] }}" @if ($item['active']) aria-current="page" @endif>
                        <i class="bi bi-{{ $item['icon'] }}" aria-hidden="true"></i>
                        <span class="hse-nav-link__label">{{ $item['label'] }}</span>
                        @if (isset($item['badge']) && $item['badge'] > 0)
                            <span class="badge rounded-pill hse-nav-badge" aria-label="{{ __('ui.nav.pending_aria', ['count' => $item['badge']]) }}">{{ $item['badge'] }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="hse-sidebar__footer">
        <span class="d-none d-lg-inline">{{ \App\Support\Branding::company() }}</span>
        <button type="button" class="btn hse-icon-btn hse-help-btn ms-auto" data-bs-toggle="modal" data-bs-target="#helpModal"
            aria-label="{{ __('ui.header.help') }}" title="{{ __('ui.header.help') }}">
            <i class="bi bi-question-circle" aria-hidden="true"></i>
        </button>
    </div>
</aside>
