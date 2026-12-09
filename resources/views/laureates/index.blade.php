@extends('layouts.app')

@section('page-title', __('laureates.public.title'))
@section('page-subtitle', __('laureates.public.subtitle'))

@section('content')
    <form method="GET" action="{{ route('laureates.index') }}" class="hse-card laureates-filter mb-2">
        <div class="laureates-filter__row">
            <label class="form-label laureates-filter__label" for="laureates-year">{{ __('laureates.fields.year') }}</label>
            <select class="form-select form-select-sm laureates-filter__select" id="laureates-year" name="year">
                <option value="">{{ __('laureates.public.all_years') }}</option>
                @foreach ($years as $availableYear)
                    <option value="{{ $availableYear }}" @selected($year === (int) $availableYear)>{{ $availableYear }}</option>
                @endforeach
            </select>
            <div class="d-flex gap-2 ms-auto">
                <button type="submit" class="btn btn-sm btn-hse">{{ __('ui.common.filters') }}</button>
                <a class="btn btn-sm btn-hse-outline" href="{{ route('laureates.index') }}">{{ __('ui.common.reset') }}</a>
            </div>
        </div>
    </form>

    @forelse ($periods as $period)
        <div class="hse-card mb-4">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-3">
                <div>
                    <h2 class="h4 mb-1">
                        {{ $period->label ?? __('laureates.admin.period_of', ['year' => $period->year]) }}
                    </h2>
                    <p class="text-body-secondary mb-0">
                        {{ $period->start_date->format('d/m/Y') }} → {{ $period->end_date->format('d/m/Y') }}
                    </p>
                </div>
                <span class="badge ms-auto {{ $period->is_closed ? 'text-bg-success' : 'text-bg-warning' }}">
                    {{ $period->is_closed ? __('laureates.state.closed') : __('laureates.state.open') }}
                </span>
            </div>

            @if ($period->laureates->isEmpty())
                <p class="text-body-secondary mb-0">{{ __('laureates.public.no_winners') }}</p>
            @else
                @php
                    // Podium slots by rank. The frame images are sliced from the
                    // Safety Champions triptych (2nd left, 1st centre, 3rd right).
                    $laureatesByRank = $period->laureates->keyBy('rank');
                    $frameSizes = [1 => [579, 772], 2 => [515, 709], 3 => [515, 709]];
                    $podiumOrder = [1 => 'order-md-2', 2 => 'order-md-1', 3 => 'order-md-3'];
                @endphp
                <div class="row g-4 align-items-start">
                    @foreach ([1, 2, 3] as $rank)
                        @php
                            $laureate = $laureatesByRank->get($rank);
                            $cod = $laureate?->cod;
                            $place = __('laureates.public.place_'.$rank);
                            [$frameWidth, $frameHeight] = $frameSizes[$rank];
                            $department = $cod?->responsibleDepartment?->displayName()
                                ?? $cod?->observerDepartment?->displayName();
                        @endphp
                        <div class="col-12 col-md-4 {{ $podiumOrder[$rank] }}">
                            <figure class="laureate-frame mb-0 {{ $rank === 1 ? 'laureate-frame--first' : '' }} {{ $laureate ? '' : 'laureate-frame--empty' }}">
                                <img class="laureate-frame__img"
                                     src="{{ asset('images/laureates/rank-'.$rank.'.webp') }}"
                                     alt="{{ $place }}"
                                     width="{{ $frameWidth }}" height="{{ $frameHeight }}"
                                     loading="lazy">
                                <figcaption>
                                    <p class="laureate-frame__place">{{ $place }}</p>
                                    <h3 class="laureate-frame__name">
                                        @if ($laureate)
                                            {{ $cod?->observer_name ?? __('cod.show.anonymous_observer') }}
                                        @else
                                            —
                                        @endif
                                    </h3>
                                    @if ($laureate)
                                        <p class="laureate-frame__meta">
                                            @if ($cod?->number)
                                                <span class="laureate-frame__number">{{ $cod->number }}</span><br>
                                            @endif
                                            @if ($cod?->type?->displayName())
                                                {{ $cod->type->displayName() }}<br>
                                            @endif
                                            @if ($cod?->site?->displayName())
                                                {{ $cod->site->displayName() }}<br>
                                            @endif
                                            @if ($department)
                                                {{ $department }}<br>
                                            @endif
                                            @if ($cod?->closed_at)
                                                {{ $cod->closed_at->timezone(config('cod.display_timezone'))->format('d/m/Y') }}
                                            @endif
                                        </p>
                                    @else
                                        <p class="laureate-frame__meta">{{ __('laureates.public.not_attributed') }}</p>
                                    @endif
                                </figcaption>
                            </figure>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @empty
        <div class="hse-card">
            <x-empty-state :title="__('laureates.public.empty_title')" :description="__('laureates.public.empty_text')" />
        </div>
    @endforelse
@endsection
