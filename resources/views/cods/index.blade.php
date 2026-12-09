@extends('layouts.app')

@php
    $statusOptions = $statuses->mapWithKeys(fn ($status) => [$status->id => $status->displayName()])->all();
    $siteOptions = $sites->mapWithKeys(fn ($site) => [$site->id => $site->displayName()])->all();
    $locationOptions = $locations->mapWithKeys(fn ($location) => [$location->id => $location->displayName() . ' — ' . ($location->site?->displayName() ?? '')])->all();
    $departmentOptions = $departments->mapWithKeys(fn ($department) => [$department->id => $department->displayName()])->all();
    $hasFilters = collect($filters)->except(['sort', 'dir'])->filter(fn ($value) => $value !== null)->isNotEmpty();
@endphp

@section('title', __('cod.search'))
@section('page-title', __('cod.search'))
@section('page-subtitle', __('cod.list.subtitle'))

@section('page-actions')
    <a class="btn btn-hse" href="{{ route('cods.create') }}">
        <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('cod.new') }}
    </a>
@endsection

@section('content')
    <form method="GET" action="{{ route('cods.index') }}" class="hse-card hse-filters mb-4" id="codFilters"
        data-endpoint="{{ route('cods.search') }}"
        data-msg-error="{{ __('cod.list.error') }}"
        data-msg-results="{{ __('cod.list.results') }}"
        data-msg-page="{{ __('ui.common.page', ['page' => ':page']) }}"
        data-msg-anonymous="{{ __('cod.list.anonymous') }}"
        data-msg-open="{{ __('cod.list.open', ['number' => ':number']) }}"
        role="search" aria-label="{{ __('ui.common.filters') }}">

        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label" for="filter-number">{{ __('cod.list.number_label') }}</label>
                <input class="form-control" type="search" id="filter-number" name="number"
                    value="{{ $filters['number'] }}" placeholder="{{ __('cod.list.number_placeholder') }}"
                    maxlength="32" autocomplete="off">
            </div>
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label" for="filter-status">{{ __('cod.fields.status') }}</label>
                <select class="form-select" id="filter-status" name="status_id">
                    <option value="">{{ __('ui.common.all') }}</option>
                    @foreach ($statusOptions as $id => $label)
                        <option value="{{ $id }}" @selected($filters['status_id'] === $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label" for="filter-q">{{ __('cod.list.text_label') }}</label>
                <input class="form-control" type="search" id="filter-q" name="q"
                    value="{{ $filters['q'] }}" placeholder="{{ __('cod.list.text_placeholder') }}"
                    maxlength="100" autocomplete="off">
            </div>

            <div class="col-12 col-md-4 col-xl-3">
                <button class="btn btn-hse-outline w-100" type="button" data-toggle-more
                    aria-expanded="{{ $hasFilters ? 'true' : 'false' }}" aria-controls="codMoreFilters">
                    <i class="bi bi-sliders" aria-hidden="true"></i> {{ __('cod.list.more_filters') }}
                </button>
            </div>
        </div>

        <div class="row g-3 align-items-end mt-1" id="codMoreFilters" @if (! $hasFilters) hidden @endif>
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label" for="filter-site">{{ __('cod.fields.site') }}</label>
                <select class="form-select" id="filter-site" name="site_id">
                    <option value="">{{ __('dashboard.filters.all_sites') }}</option>
                    @foreach ($siteOptions as $id => $label)
                        <option value="{{ $id }}" @selected($filters['site_id'] === $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label" for="filter-location">{{ __('cod.fields.location') }}</label>
                <select class="form-select" id="filter-location" name="location_id">
                    <option value="">{{ __('ui.common.all') }}</option>
                    @foreach ($locationOptions as $id => $label)
                        <option value="{{ $id }}" @selected($filters['location_id'] === $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-3">
                <label class="form-label" for="filter-department">{{ __('cod.list.department') }}</label>
                <select class="form-select" id="filter-department" name="department_id">
                    <option value="">{{ __('dashboard.filters.all_departments') }}</option>
                    @foreach ($departmentOptions as $id => $label)
                        <option value="{{ $id }}" @selected($filters['department_id'] === $id)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="filter-from">{{ __('cod.list.period_from') }}</label>
                <input class="form-control" type="date" id="filter-from" name="from" value="{{ $filters['from'] }}">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="filter-to">{{ __('cod.list.period_to') }}</label>
                <input class="form-control" type="date" id="filter-to" name="to" value="{{ $filters['to'] }}">
            </div>
            <div class="col-6 col-md-4 col-xl-2">
                <label class="form-label" for="filter-dir">{{ __('cod.list.order') }}</label>
                <select class="form-select" id="filter-dir" name="dir">
                    <option value="desc" @selected($filters['dir'] === 'desc')>{{ __('cod.list.sort_desc') }}</option>
                    <option value="asc" @selected($filters['dir'] === 'asc')>{{ __('cod.list.sort_asc') }}</option>
                </select>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mt-3">
            <button class="btn btn-hse" type="submit">
                <i class="bi bi-search" aria-hidden="true"></i> {{ __('ui.common.search') }}
            </button>
            <a class="btn btn-hse-outline" href="{{ route('cods.index') }}">
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> {{ __('ui.common.reset') }}
            </a>
            @if ($canExport)
                <a class="btn btn-hse-outline ms-auto" href="{{ route('cods.export.xlsx', request()->query()) }}"
                    data-export-link data-export-base="{{ route('cods.export.xlsx') }}">
                    <i class="bi bi-file-earmark-excel" aria-hidden="true"></i> {{ __('cod.list.export_excel') }}
                </a>
            @endif
        </div>
    </form>

    <section class="hse-card" aria-labelledby="cod-results-title">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2 class="hse-card__title mb-0" id="cod-results-title">{{ __('cod.title') }}</h2>
            <p class="hse-results-count mb-0" aria-live="polite" data-results-count></p>
        </div>

        <noscript>
            <p class="alert alert-warning mt-3 mb-0" role="note">{{ __('cod.list.noscript') }}</p>
        </noscript>

        <div class="table-responsive mt-3" data-results-table-wrapper hidden>
            <table class="table hse-table align-middle mb-0">
                <caption class="visually-hidden">{{ __('cod.title') }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ __('cod.fields.number') }}</th>
                        <th scope="col">{{ __('cod.fields.type') }}</th>
                        <th scope="col">{{ __('cod.fields.status') }}</th>
                        <th scope="col">{{ __('cod.fields.observed_date') }}</th>
                        <th scope="col">{{ __('cod.fields.site') }}</th>
                        <th scope="col">{{ __('cod.list.department') }}</th>
                        <th scope="col">{{ __('cod.list.observer') }}</th>
                        <th scope="col" class="text-end">{{ __('ui.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody data-results-body></tbody>
            </table>
        </div>

        <div data-results-empty hidden>
            <x-empty-state icon="inbox" :title="__('cod.list.empty_title')" :description="__('cod.list.empty_text')">
                <x-slot:action>
                    <a class="btn btn-hse" href="{{ route('cods.create') }}">{{ __('cod.new') }}</a>
                </x-slot:action>
            </x-empty-state>
        </div>

        <div class="d-flex justify-content-between align-items-center gap-2 mt-3" data-results-pager hidden>
            <button class="btn btn-sm btn-hse-outline" type="button" data-page-prev>
                <i class="bi bi-chevron-left" aria-hidden="true"></i> {{ __('ui.common.previous') }}
            </button>
            <span class="small text-body-secondary" data-page-info aria-live="polite"></span>
            <button class="btn btn-sm btn-hse-outline" type="button" data-page-next>
                {{ __('ui.common.next') }} <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </button>
        </div>

        <p class="alert alert-danger mt-3 mb-0" role="alert" hidden data-results-error></p>
    </section>
@endsection

@push('scripts')
    <script>
        (function () {
            var form = document.getElementById('codFilters');
            if (!form || !window.hse) { return; }

            var body = document.querySelector('[data-results-body]');
            var tableWrapper = document.querySelector('[data-results-table-wrapper]');
            var empty = document.querySelector('[data-results-empty]');
            var pager = document.querySelector('[data-results-pager]');
            var pageInfo = document.querySelector('[data-page-info]');
            var counter = document.querySelector('[data-results-count]');
            var error = document.querySelector('[data-results-error]');
            var prev = document.querySelector('[data-page-prev]');
            var next = document.querySelector('[data-page-next]');
            var more = form.querySelector('[data-toggle-more]');
            var morePanel = document.getElementById('codMoreFilters');
            var page = 1;
            var lastPage = 1;

            function cell(text, className) {
                var td = document.createElement('td');
                td.textContent = text === null || text === undefined ? '' : text;
                if (className) { td.className = className; }
                return td;
            }

            function statusCell(status) {
                var td = document.createElement('td');
                var badge = document.createElement('span');
                badge.className = 'badge hse-badge';
                badge.style.setProperty('--hse-badge-color', status.color || '#6c757d');
                badge.textContent = status.label || '';
                td.appendChild(badge);
                return td;
            }

            function render(rows) {
                body.replaceChildren();

                rows.forEach(function (row) {
                    var tr = document.createElement('tr');
                    var numberCell = cell(row.number, 'fw-semibold');
                    var link = document.createElement('a');
                    link.href = row.url;
                    link.textContent = row.number;
                    numberCell.replaceChildren(link);
                    tr.appendChild(numberCell);
                    tr.appendChild(cell(row.type));
                    tr.appendChild(statusCell(row.status || {}));
                    tr.appendChild(cell([row.observed_date, row.observed_time].filter(Boolean).join(' ')));
                    tr.appendChild(cell(row.site));
                    tr.appendChild(cell(row.department));
                    tr.appendChild(cell(row.is_anonymous ? form.dataset.msgAnonymous : row.observer));

                    var actions = document.createElement('td');
                    actions.className = 'text-end';
                    var open = document.createElement('a');
                    open.className = 'btn btn-sm btn-hse-outline';
                    open.href = row.url;
                    open.setAttribute('aria-label', form.dataset.msgOpen.replace(':number', row.number));
                    open.innerHTML = '<i class="bi bi-eye" aria-hidden="true"></i>';
                    actions.appendChild(open);
                    tr.appendChild(actions);

                    body.appendChild(tr);
                });
            }

            function renderPager(meta) {
                lastPage = meta.last_page || 1;
                pager.hidden = lastPage <= 1;
                prev.disabled = meta.page <= 1;
                next.disabled = meta.page >= lastPage;
                pageInfo.textContent = form.dataset.msgPage.replace(':page', meta.page) + ' / ' + lastPage;
            }

            function load(target) {
                page = Math.max(1, target || 1);
                var params = new URLSearchParams(new FormData(form));
                Array.from(params.keys()).forEach(function (key) {
                    if (params.get(key) === '') { params.delete(key); }
                });
                params.set('page', String(page));
                error.hidden = true;
                form.setAttribute('aria-busy', 'true');

                window.hse.ajax(form.dataset.endpoint + '?' + params.toString())
                    .then(function (payload) {
                        var rows = (payload && payload.data) || [];
                        var meta = (payload && payload.meta) || { total: 0, page: 1, last_page: 1 };
                        render(rows);
                        tableWrapper.hidden = rows.length === 0;
                        empty.hidden = rows.length > 0;
                        counter.textContent = form.dataset.msgResults.replace(':total', meta.total);
                        renderPager(meta);
                        var exportLink = document.querySelector('[data-export-link]');
                        if (exportLink) {
                            var exportParams = new URLSearchParams(params);
                            exportParams.delete('page');
                            var exportQuery = exportParams.toString();
                            exportLink.href = exportLink.dataset.exportBase + (exportQuery ? '?' + exportQuery : '');
                        }
                        if (window.history && window.history.replaceState) {
                            var clean = new URLSearchParams(params);
                            clean.delete('page');
                            var query = clean.toString();
                            window.history.replaceState(null, '', form.action + (query ? '?' + query : ''));
                        }
                    })
                    .catch(function () {
                        error.textContent = form.dataset.msgError;
                        error.hidden = false;
                    })
                    .finally(function () {
                        form.removeAttribute('aria-busy');
                    });
            }

            form.addEventListener('submit', function (event) {
                event.preventDefault();
                load(1);
            });
            form.addEventListener('change', function (event) {
                if (event.target.matches('select, input[type="date"]')) { load(1); }
            });

            more.addEventListener('click', function () {
                var open = morePanel.hidden;
                morePanel.hidden = !open;
                more.setAttribute('aria-expanded', open ? 'true' : 'false');
            });

            prev.addEventListener('click', function () { if (page > 1) { load(page - 1); } });
            next.addEventListener('click', function () { if (page < lastPage) { load(page + 1); } });

            load(1);
        })();
    </script>
@endpush
