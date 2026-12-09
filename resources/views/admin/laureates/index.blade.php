@extends('layouts.app')

@section('page-title', __('admin.laureates'))
@section('page-subtitle', __('laureates.admin.subtitle'))

@section('content')
    @if ($errors->has('laureates'))
        <div class="alert alert-danger" role="alert">{{ $errors->first('laureates') }}</div>
    @endif

    <div class="row g-4">
        <div class="col-12 col-xl-4">
            <div class="hse-card h-100">
                <h2 class="h5 mb-3">{{ __('laureates.admin.new_period') }}</h2>

                <form method="POST" action="{{ route('admin.laureates.periods.store') }}">
                    @csrf

                    <x-form.input name="year" type="number" :label="__('laureates.fields.year')"
                        :value="old('year', now()->year)" required />
                    <x-form.input name="label" :label="__('laureates.fields.label')"
                        :value="old('label')" :maxlength="150"
                        :help="__('laureates.admin.label_help')" />
                    <x-form.input name="start_date" type="date" :label="__('laureates.fields.start_date')"
                        :value="old('start_date')" required />
                    <x-form.input name="end_date" type="date" :label="__('laureates.fields.end_date')"
                        :value="old('end_date')" required />

                    <button type="submit" class="btn btn-hse">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('laureates.admin.create') }}
                    </button>
                </form>
            </div>
        </div>

        <div class="col-12 col-xl-8">
            <div class="hse-card h-100">
                <h2 class="h5 mb-3">{{ __('laureates.admin.periods') }}</h2>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('laureates.fields.year') }}</th>
                                <th scope="col">{{ __('laureates.fields.label') }}</th>
                                <th scope="col">{{ __('laureates.fields.dates') }}</th>
                                <th scope="col" class="text-center">{{ __('laureates.fields.winners') }}</th>
                                <th scope="col">{{ __('laureates.fields.state') }}</th>
                                <th scope="col" class="text-end">{{ __('ui.common.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($periods as $period)
                                <tr @if ($selected?->is($period)) class="table-active" @endif>
                                    <td class="fw-semibold">{{ $period->year }}</td>
                                    <td>{{ $period->label ?? __('laureates.admin.no_label') }}</td>
                                    <td class="small">
                                        {{ $period->start_date->format('d/m/Y') }} → {{ $period->end_date->format('d/m/Y') }}
                                    </td>
                                    <td class="text-center">{{ $period->laureates_count }}/3</td>
                                    <td>
                                        <span class="badge {{ $period->is_closed ? 'text-bg-success' : 'text-bg-warning' }}">
                                            {{ $period->is_closed ? __('laureates.state.closed') : __('laureates.state.open') }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <a class="btn btn-sm btn-hse-outline"
                                            href="{{ route('admin.laureates.index', ['period' => $period->getKey()]) }}">
                                            {{ __('laureates.admin.open') }}
                                        </a>
                                        <a class="btn btn-sm btn-outline-secondary"
                                            href="{{ route('admin.laureates.periods.export', $period) }}">
                                            {{ __('ui.common.export') }}
                                        </a>
                                        @unless ($period->is_closed)
                                            <form method="POST" class="d-inline"
                                                action="{{ route('admin.laureates.periods.destroy', $period) }}"
                                                onsubmit="return confirm('{{ __('laureates.admin.confirm_delete_period') }}');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                                    <i class="bi bi-trash" aria-hidden="true"></i> {{ __('laureates.admin.delete_period') }}
                                                </button>
                                            </form>
                                        @endunless
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-body-secondary">{{ __('laureates.admin.no_periods') }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @if ($selected)
        <div class="hse-card mt-4">
            <div class="d-flex flex-wrap align-items-start gap-3">
                <div>
                    <h2 class="h4 mb-1">
                        {{ $selected->label ?? __('laureates.admin.period_of', ['year' => $selected->year]) }}
                    </h2>
                    <p class="text-body-secondary mb-0">
                        {{ $selected->start_date->format('d/m/Y') }} → {{ $selected->end_date->format('d/m/Y') }}
                        · {{ $selected->is_closed ? __('laureates.state.closed') : __('laureates.state.open') }}
                    </p>
                </div>

                <div class="ms-auto d-flex flex-wrap gap-2">
                    <a class="btn btn-hse-outline btn-sm" href="{{ route('admin.laureates.periods.export', $selected) }}">
                        <i class="bi bi-file-earmark-excel" aria-hidden="true"></i> {{ __('laureates.admin.export_list') }}
                    </a>

                    @if ($selected->is_closed)
                        <form method="POST" action="{{ route('admin.laureates.periods.reopen', $selected) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-warning">
                                {{ __('laureates.admin.reopen') }}
                            </button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.laureates.periods.close', $selected) }}"
                            onsubmit="return confirm('{{ __('laureates.admin.confirm_close') }}');">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-success">
                                {{ __('laureates.admin.close') }}
                            </button>
                        </form>
                        <form method="POST" action="{{ route('admin.laureates.periods.destroy', $selected) }}"
                            onsubmit="return confirm('{{ __('laureates.admin.confirm_delete_period') }}');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                <i class="bi bi-trash" aria-hidden="true"></i> {{ __('laureates.admin.delete_period') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="row g-4 mt-1">
            <div class="col-12 col-xl-7">
                <div class="hse-card h-100">
                    <h2 class="h5 mb-3">{{ __('laureates.admin.eligible_title') }}</h2>

                    @if ($selected->is_closed)
                        <div class="alert alert-info mb-0" role="status">{{ __('laureates.admin.closed_notice') }}</div>
                    @else
                        <form method="GET" action="{{ route('admin.laureates.index') }}" class="mb-3">
                            <input type="hidden" name="period" value="{{ $selected->getKey() }}">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="eligible-q">{{ __('ui.common.search') }}</label>
                                    <input type="search" class="form-control" id="eligible-q" name="q"
                                        value="{{ $filters['q'] }}" placeholder="{{ __('laureates.admin.search_placeholder') }}">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="eligible-site">{{ __('laureates.fields.site') }}</label>
                                    <select class="form-select" id="eligible-site" name="site_id">
                                        <option value="">{{ __('ui.common.all') }}</option>
                                        @foreach ($sites as $site)
                                            <option value="{{ $site->getKey() }}" @selected($filters['site_id'] === $site->getKey())>
                                                {{ $site->displayName() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="eligible-department">{{ __('laureates.fields.department') }}</label>
                                    <select class="form-select" id="eligible-department" name="department_id">
                                        <option value="">{{ __('ui.common.all') }}</option>
                                        @foreach ($departments as $department)
                                            <option value="{{ $department->getKey() }}" @selected($filters['department_id'] === $department->getKey())>
                                                {{ $department->displayName() }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-2 d-flex gap-2">
                                    <button type="submit" class="btn btn-hse w-100">{{ __('ui.common.search') }}</button>
                                </div>
                            </div>
                        </form>

                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('cod.fields.number') }}</th>
                                        <th scope="col">{{ __('cod.fields.type') }}</th>
                                        <th scope="col">{{ __('cod.fields.site') }}</th>
                                        <th scope="col">{{ __('cod.fields.observed_date') }}</th>
                                        <th scope="col">{{ __('cod.fields.observer_name') }}</th>
                                        <th scope="col" class="text-end">{{ __('ui.common.actions') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($eligible as $cod)
                                        <tr>
                                            <td class="fw-semibold">{{ $cod->number }}</td>
                                            <td>{{ $cod->type?->displayName() }}</td>
                                            <td>{{ $cod->site?->displayName() }}</td>
                                            <td class="small">{{ $cod->observed_date?->timezone(config('cod.display_timezone'))->format('d/m/Y') }}</td>
                                            <td>{{ $cod->observer_name ?? __('cod.show.anonymous_observer') }}</td>
                                            <td class="text-end">
                                                @if ($winners->contains('cod_id', $cod->getKey()))
                                                    <span class="badge text-bg-success">{{ __('laureates.admin.already_winner') }}</span>
                                                @else
                                                    <form method="POST"
                                                        action="{{ route('admin.laureates.periods.winners.store', $selected) }}">
                                                        @csrf
                                                        <input type="hidden" name="cod_id" value="{{ $cod->getKey() }}">
                                                        <button type="submit" class="btn btn-sm btn-hse"
                                                            @disabled($winners->count() >= 3)>
                                                            {{ __('ui.common.add') }}
                                                        </button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-body-secondary">{{ __('laureates.admin.no_eligible') }}</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-3">
                            <x-pagination :paginator="$eligible" />
                        </div>
                    @endif
                </div>
            </div>

            <div class="col-12 col-xl-5">
                <div class="hse-card h-100">
                    <h2 class="h5 mb-3">{{ __('laureates.admin.winners_title') }}</h2>

                    @if ($winners->isEmpty())
                        <p class="text-body-secondary mb-0">{{ __('laureates.admin.no_winners') }}</p>
                    @else
                        <form method="POST" action="{{ route('admin.laureates.periods.save', $selected) }}">
                            @csrf
                            <ol class="list-unstyled mb-3" id="winnersList">
                                @foreach ($winners as $laureate)
                                    <li class="d-flex align-items-start gap-2 border rounded p-2 mb-2"
                                        data-winner-id="{{ $laureate->getKey() }}">
                                        <span class="badge text-bg-dark" data-rank-badge>{{ $laureate->rank }}</span>
                                        <div class="flex-grow-1">
                                            <div class="fw-semibold">{{ $laureate->cod?->number }}</div>
                                            <div class="small text-body-secondary">
                                                {{ $laureate->cod?->type?->displayName() }}
                                                · {{ $laureate->cod?->site?->displayName() }}
                                            </div>
                                            <div class="small text-body-secondary">
                                                {{ __('cod.fields.observer_name') }}: {{ $laureate->cod?->observer_name ?? __('cod.show.anonymous_observer') }}
                                            </div>
                                        </div>
                                        <div class="d-flex flex-column gap-1">
                                            @unless ($selected->is_closed)
                                                <button type="button" class="btn btn-sm btn-outline-secondary py-0"
                                                    data-move="up" aria-label="{{ __('laureates.admin.move_up') }}">↑</button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary py-0"
                                                    data-move="down" aria-label="{{ __('laureates.admin.move_down') }}">↓</button>
                                            @endunless
                                        </div>
                                        <input type="hidden" name="winners[]" value="{{ $laureate->getKey() }}">
                                    </li>
                                @endforeach
                            </ol>

                            @unless ($selected->is_closed)
                                <button type="submit" class="btn btn-hse">{{ __('laureates.admin.save_order') }}</button>
                            @endunless
                        </form>

                        @unless ($selected->is_closed)
                            <hr>
                            <div class="d-flex flex-column gap-2">
                                @foreach ($winners as $laureate)
                                    <form method="POST"
                                        action="{{ route('admin.laureates.periods.winners.destroy', [$selected, $laureate]) }}"
                                        onsubmit="return confirm('{{ __('laureates.admin.confirm_remove') }}');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                            {{ __('laureates.admin.remove') }} — {{ $laureate->cod?->number }}
                                        </button>
                                    </form>
                                @endforeach
                            </div>
                        @endunless
                    @endif
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var list = document.getElementById('winnersList');
        if (!list) return;

        list.addEventListener('click', function (event) {
            var button = event.target.closest('[data-move]');
            if (!button) return;

            var row = button.closest('li');
            if (button.dataset.move === 'up' && row.previousElementSibling) {
                list.insertBefore(row, row.previousElementSibling);
            } else if (button.dataset.move === 'down' && row.nextElementSibling) {
                list.insertBefore(row.nextElementSibling, row);
            }

            Array.prototype.forEach.call(list.children, function (item, index) {
                var badge = item.querySelector('[data-rank-badge]');
                if (badge) badge.textContent = index + 1;
            });
        });
    });
</script>
@endpush
