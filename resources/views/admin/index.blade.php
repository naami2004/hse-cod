@extends('layouts.app')

@section('page-title', __('admin.dashboard.title'))
@section('page-subtitle', __('admin.dashboard.subtitle'))

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6">
            <div class="hse-card h-100">
                <p class="text-body-secondary mb-1">{{ __('admin.dashboard.users') }}</p>
                <p class="display-6 fw-semibold mb-0">{{ $counts['users'] }}</p>
                <a class="btn btn-hse-outline btn-sm mt-3" href="{{ route('admin.users.index') }}">
                    <i class="bi bi-people" aria-hidden="true"></i> {{ __('admin.dashboard.open') }}
                </a>
            </div>
        </div>
        <div class="col-12 col-md-6">
            <div class="hse-card h-100">
                <p class="text-body-secondary mb-1">{{ __('admin.dashboard.cods') }}</p>
                <p class="display-6 fw-semibold mb-0">{{ $counts['cods'] }}</p>
            </div>
        </div>
    </div>

    <div class="row g-3">
        @foreach ([
            ['key' => 'departments', 'count' => $counts['departments'], 'route' => 'admin.departments.index', 'icon' => 'diagram-3'],
            ['key' => 'sites', 'count' => $counts['sites'], 'route' => 'admin.sites.index', 'icon' => 'geo-alt'],
            ['key' => 'locations', 'count' => $counts['locations'], 'route' => 'admin.locations.index', 'icon' => 'pin-map'],
            ['key' => 'cod_types', 'count' => $counts['cod_types'], 'route' => 'admin.cod-types.index', 'icon' => 'tags'],
            ['key' => 'cod_statuses', 'count' => null, 'route' => 'admin.cod-statuses.index', 'icon' => 'signpost-split'],
            ['key' => 'laureates', 'count' => null, 'route' => 'admin.laureates.index', 'icon' => 'trophy'],
            ['key' => 'cod_import', 'count' => null, 'route' => 'admin.cod-import.index', 'icon' => 'file-earmark-arrow-up'],
            ['key' => 'settings', 'count' => null, 'route' => 'admin.settings.index', 'icon' => 'sliders'],
        ] as $card)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="hse-card h-100 d-flex flex-column">
                    <h2 class="h5">
                        <i class="bi bi-{{ $card['icon'] }}" aria-hidden="true"></i>
                        {{ __('admin.'.$card['key']) }}
                    </h2>
                    @if ($card['count'] !== null)
                        <p class="display-6 fw-semibold mb-0">{{ $card['count'] }}</p>
                    @endif
                    <a class="btn btn-hse-outline btn-sm mt-auto align-self-start" href="{{ route($card['route']) }}">
                        {{ __('admin.dashboard.open') }}
                    </a>
                </div>
            </div>
        @endforeach
    </div>
@endsection
