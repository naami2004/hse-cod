@extends('layouts.app')

@php
    $range = $kpis['range'];
    $formatDate = fn (string $date) => \Illuminate\Support\Carbon::parse($date)->format('d/m/Y');
    $formatPercent = fn (?float $value) => $value === null
        ? '—'
        : rtrim(rtrim(number_format($value, 1, app()->getLocale() === 'en' ? '.' : ',', ''), '0'), ',.') . ' %';
    $arcLength = 251.33; // half circle of radius 80
    $cards = [
        'global' => __('dashboard.cards.global'),
        'tft' => __('dashboard.cards.tft'),
        'hmd' => __('dashboard.cards.hmd'),
        'custom' => __('dashboard.cards.custom'),
    ];
    $monthly = $charts['monthly'];
    $statusTotal = collect($charts['by_status'])->sum('total');
    $breakdownHasData = collect($kpis['breakdown'])->sum('created') > 0;
@endphp

@section('title', __('dashboard.title'))
@section('page-title', __('dashboard.title'))
@section('page-subtitle', __('dashboard.subtitle', ['from' => $formatDate($range['from']), 'to' => $formatDate($range['to'])]))

@section('content')
    <form method="GET" action="{{ route('home') }}" class="hse-card hse-filters mb-4" id="dashboardFilters" aria-label="{{ __('ui.common.filters') }}">
        <div class="row g-3 align-items-end">
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="filter-year">{{ __('dashboard.filters.year') }}</label>
                <select class="form-select" id="filter-year" name="year">
                    @foreach ($years as $year)
                        <option value="{{ $year }}" @selected($filters['year'] === $year)>{{ $year }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="filter-period">{{ __('dashboard.filters.period') }}</label>
                <select class="form-select" id="filter-period" name="period" data-period-select>
                    @foreach (['annual', 'semester', 'month', 'custom'] as $period)
                        <option value="{{ $period }}" @selected($filters['period'] === $period)>{{ __('dashboard.filters.' . $period) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2" data-period-field="semester" @if ($filters['period'] !== 'semester') hidden @endif>
                <label class="form-label" for="filter-semester">{{ __('dashboard.filters.semester_label') }}</label>
                <select class="form-select" id="filter-semester" name="semester">
                    <option value="1" @selected($filters['semester'] === 1)>{{ __('dashboard.filters.semester_1') }}</option>
                    <option value="2" @selected($filters['semester'] === 2)>{{ __('dashboard.filters.semester_2') }}</option>
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2" data-period-field="month" @if ($filters['period'] !== 'month') hidden @endif>
                <label class="form-label" for="filter-month">{{ __('dashboard.filters.month_label') }}</label>
                <select class="form-select" id="filter-month" name="month">
                    @foreach (range(1, 12) as $month)
                        <option value="{{ $month }}" @selected($filters['month'] === $month)>
                            {{ \Illuminate\Support\Carbon::create(2000, $month, 1)->locale(app()->getLocale())->isoFormat('MMMM') }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2" data-period-field="custom" @if ($filters['period'] !== 'custom') hidden @endif>
                <label class="form-label" for="filter-from">{{ __('dashboard.filters.from') }}</label>
                <input class="form-control" type="date" id="filter-from" name="from" value="{{ $filters['from'] }}">
            </div>
            <div class="col-6 col-md-3 col-xl-2" data-period-field="custom" @if ($filters['period'] !== 'custom') hidden @endif>
                <label class="form-label" for="filter-to">{{ __('dashboard.filters.to') }}</label>
                <input class="form-control" type="date" id="filter-to" name="to" value="{{ $filters['to'] }}">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="filter-site">{{ __('dashboard.filters.site') }}</label>
                <select class="form-select" id="filter-site" name="site_id">
                    <option value="">{{ __('dashboard.filters.all_sites') }}</option>
                    @foreach ($sites as $site)
                        <option value="{{ $site->id }}" @selected($filters['site_id'] === $site->id)>{{ $site->displayName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="filter-department">{{ __('dashboard.filters.department') }}</label>
                <select class="form-select" id="filter-department" name="department_id">
                    <option value="">{{ __('dashboard.filters.all_departments') }}</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected($filters['department_id'] === $department->id)>{{ $department->displayName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label class="form-label" for="filter-group">{{ __('dashboard.filters.group') }}</label>
                <select class="form-select" id="filter-group" name="group">
                    <option value="site" @selected($filters['group'] === 'site')>{{ __('dashboard.filters.group_site') }}</option>
                    <option value="department" @selected($filters['group'] === 'department')>{{ __('dashboard.filters.group_department') }}</option>
                </select>
            </div>
            <div class="col-12 col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-hse">
                    <i class="bi bi-funnel" aria-hidden="true"></i> {{ __('ui.common.apply') }}
                </button>
                <a class="btn btn-hse-outline" href="{{ route('home') }}">{{ __('ui.common.reset') }}</a>
            </div>
        </div>
    </form>

    <div class="row g-3 g-lg-4 mb-4">
        @foreach ($cards as $key => $title)
            @php
                $card = $kpis['cards'][$key];
                $value = $card['advancement'];
                $filled = $value === null ? 0 : round(min(100, max(0, $value)) / 100 * $arcLength, 2);
                $aria = $value === null
                    ? __('dashboard.cards.gauge_aria_empty', ['title' => $title])
                    : __('dashboard.cards.gauge_aria', ['title' => $title, 'value' => $formatPercent($value)]);
            @endphp
            <div class="col-12 col-sm-6 col-xl-3">
                <section class="hse-kpi" aria-label="{{ $aria }}">
                    <h2 class="hse-kpi__title">{{ $title }}</h2>
                    <div class="hse-kpi__gauge" dir="ltr">
                        <svg viewBox="0 0 200 112" role="img" aria-hidden="true" focusable="false">
                            <path class="hse-kpi__track" d="M 20 100 A 80 80 0 0 1 180 100" />
                            @if ($filled > 0)
                                <path class="hse-kpi__arc" d="M 20 100 A 80 80 0 0 1 180 100"
                                    stroke-dasharray="{{ $filled }} {{ $arcLength }}" />
                            @endif
                            <path class="hse-kpi__core" d="M 52 100 A 48 48 0 0 1 148 100 Z" />
                        </svg>
                        <span class="hse-kpi__value">{{ $formatPercent($value) }}</span>
                    </div>
                    <p class="hse-kpi__detail">
                        @if ($card['created'] === 0)
                            {{ __('dashboard.cards.no_data') }}
                        @else
                            {{ __('dashboard.cards.detail', ['done' => $card['closed'] + $card['cancelled'], 'created' => $card['created']]) }}
                        @endif
                    </p>
                </section>
            </div>
        @endforeach
    </div>

    <div class="row g-3 g-lg-4">
        <div class="col-12 col-xl-7">
            <section class="hse-card h-100" aria-labelledby="breakdown-title">
                <h2 class="hse-card__title" id="breakdown-title">{{ __('dashboard.breakdown.title_' . $filters['group']) }}</h2>
                @if ($breakdownHasData)
                    <div class="table-responsive">
                        <table class="table hse-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('dashboard.breakdown.label_' . $filters['group']) }}</th>
                                    <th scope="col" class="text-end">{{ __('dashboard.breakdown.created') }}</th>
                                    <th scope="col" class="text-end">{{ __('dashboard.breakdown.closed') }}</th>
                                    <th scope="col" class="text-end">{{ __('dashboard.breakdown.cancelled') }}</th>
                                    <th scope="col" class="text-end">{{ __('dashboard.breakdown.pending') }}</th>
                                    <th scope="col" class="text-end">{{ __('dashboard.breakdown.advancement') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($kpis['breakdown'] as $row)
                                    @continue($row['created'] === 0)
                                    <tr>
                                        <th scope="row" class="fw-semibold">{{ $row['unassigned'] ? __('dashboard.breakdown.unassigned') : $row['label'] }}</th>
                                        <td class="text-end">{{ $row['created'] }}</td>
                                        <td class="text-end">{{ $row['closed'] }}</td>
                                        <td class="text-end">{{ $row['cancelled'] }}</td>
                                        <td class="text-end">{{ $row['pending'] }}</td>
                                        <td class="text-end fw-semibold">{{ $formatPercent($row['advancement']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="bar-chart" :title="__('dashboard.breakdown.empty')" />
                @endif
            </section>
        </div>

        <div class="col-12 col-xl-5">
            <section class="hse-card h-100" aria-labelledby="status-title">
                <h2 class="hse-card__title" id="status-title">{{ __('dashboard.charts.status_title') }}</h2>
                @if ($statusTotal > 0)
                    <ul class="hse-status-bars list-unstyled mb-0">
                        @foreach ($charts['by_status'] as $status)
                            <li>
                                <a class="hse-status-bars__link d-flex justify-content-between gap-2"
                                   href="{{ route('cods.index', array_filter([
                                       'status_id' => $status['id'],
                                       'site_id' => $filters['site_id'] ?? null,
                                   ], static fn ($v) => $v !== null && $v !== '')) }}"
                                   aria-label="{{ __('dashboard.charts.status_link_label', ['label' => $status['label'], 'total' => $status['total']]) }}">
                                    <span>{{ $status['label'] }}</span>
                                    <span class="fw-semibold">{{ $status['total'] }}</span>
                                </a>
                                <div class="hse-status-bars__track" aria-hidden="true">
                                    <div class="hse-status-bars__fill" style="width: {{ round($status['total'] / $statusTotal * 100, 1) }}%; background: {{ $status['color'] }};"></div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <x-empty-state icon="pie-chart" :title="__('dashboard.charts.status_empty')" />
                @endif
            </section>
        </div>

        <div class="col-12">
            <section class="hse-card" aria-labelledby="monthly-title">
                <h2 class="hse-card__title" id="monthly-title">{{ __('dashboard.charts.monthly_title', ['year' => $filters['year']]) }}</h2>
                @if ($monthly['total'] > 0)
                    <div class="hse-chart">
                        <canvas id="monthlyChart" role="img" aria-label="{{ __('dashboard.charts.monthly_title', ['year' => $filters['year']]) }}"></canvas>
                    </div>
                    {{-- The wrapper clips the table: overflow on a table element does not. --}}
                    <div class="visually-hidden">
                        <table>
                            <caption>{{ __('dashboard.charts.monthly_title', ['year' => $filters['year']]) }}</caption>
                            <thead><tr>@foreach ($monthly['labels'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                            <tbody><tr>@foreach ($monthly['created'] as $count)<td>{{ $count }}</td>@endforeach</tr></tbody>
                        </table>
                    </div>
                @else
                    <x-empty-state icon="graph-up" :title="__('dashboard.charts.monthly_empty', ['year' => $filters['year']])" />
                @endif
            </section>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var select = document.querySelector('[data-period-select]');
            function syncPeriod() {
                document.querySelectorAll('[data-period-field]').forEach(function (field) {
                    field.hidden = field.dataset.periodField !== select.value;
                });
            }
            if (select) {
                select.addEventListener('change', syncPeriod);
            }
        })();
    </script>
    @if ($monthly['total'] > 0)
        <script src="{{ asset('vendor/chartjs/chart.umd.min.js') }}"></script>
        <script>
            (function () {
                var canvas = document.getElementById('monthlyChart');
                if (!canvas || !window.Chart) { return; }
                var styles = getComputedStyle(document.documentElement);
                var color = function (name) { return styles.getPropertyValue(name).trim(); };
                new Chart(canvas, {
                    type: 'bar',
                    data: {
                        labels: @json($monthly['labels']),
                        datasets: [{
                            label: @json(__('dashboard.charts.monthly_series')),
                            data: @json($monthly['created']),
                            backgroundColor: color('--hse-kpi-arc') || '#FFC95C',
                            borderRadius: 6,
                            maxBarThickness: 42
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { ticks: { color: color('--hse-muted') }, grid: { display: false } },
                            y: { beginAtZero: true, ticks: { precision: 0, color: color('--hse-muted') }, grid: { color: color('--hse-border') } }
                        }
                    }
                });
            })();
        </script>
    @endif
@endpush
