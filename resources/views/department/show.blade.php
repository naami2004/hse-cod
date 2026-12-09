@extends('layouts.department-link')

@php
    $timezone = (string) config('cod.display_timezone');
    $formatDate = fn ($date) => $date === null ? null : $date->copy()->timezone($timezone)->format('d/m/Y');
    $formatDateTime = fn ($date) => $date === null ? null : $date->copy()->timezone($timezone)->format('d/m/Y H:i');
    $locationLabel = $cod->location?->displayName() ?? $cod->location_free_text;
@endphp

@section('title', __('cod.department_link.page_title', ['number' => $cod->number]))

@section('content')
    <div class="hse-public__content">
        <section class="hse-card hse-detail" aria-labelledby="dept-title">
            <h1 class="hse-detail__section-title" id="dept-title">
                {{ __('cod.department_link.page_title', ['number' => $cod->number]) }}
            </h1>

            <p class="text-body-secondary">
                {{ __('cod.department_link.intro', ['number' => $cod->number, 'department' => $link->department?->displayName()]) }}
            </p>

            <dl class="hse-detail__grid">
                <div class="hse-detail__row">
                    <dt>{{ __('cod.fields.number') }}</dt>
                    <dd>{{ $cod->number }}</dd>
                </div>
                <div class="hse-detail__row">
                    <dt>{{ __('cod.fields.type') }}</dt>
                    <dd>{{ $cod->type?->displayName() }}</dd>
                </div>
                <div class="hse-detail__row">
                    <dt>{{ __('cod.fields.site') }}</dt>
                    <dd>{{ $cod->site?->displayName() }}</dd>
                </div>
                <div class="hse-detail__row">
                    <dt>{{ __('cod.fields.location') }}</dt>
                    <dd>{{ $locationLabel ?? __('cod.show.not_set') }}</dd>
                </div>
                <div class="hse-detail__row">
                    <dt>{{ __('cod.fields.observed_date') }}</dt>
                    <dd>{{ $formatDate($cod->observed_date) }}</dd>
                </div>
                <div class="hse-detail__row">
                    <dt>{{ __('cod.fields.observed_time') }}</dt>
                    <dd>{{ substr((string) $cod->observed_time, 0, 5) }}</dd>
                </div>
                <div class="hse-detail__row hse-detail__row--wide">
                    <dt>{{ __('cod.fields.observation') }}</dt>
                    <dd class="hse-detail__text">{{ $cod->observation }}</dd>
                </div>
                <div class="hse-detail__row hse-detail__row--wide">
                    <dt>{{ __('cod.fields.immediate_corrective_actions') }}</dt>
                    <dd class="hse-detail__text">{{ $cod->immediate_corrective_actions ?? __('cod.show.not_set') }}</dd>
                </div>
            </dl>

            @if ($link->submitted_at !== null)
                <p class="hse-signature">
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    {{ __('cod.department_link.submitted_on', ['date' => $formatDateTime($link->submitted_at)]) }}
                </p>
            @endif

            <h2 class="hse-detail__section-title">{{ __('cod.department_link.action_title') }}</h2>

            <form method="POST" action="{{ route('department-link.submit', $token) }}">
                @csrf
                <x-form.textarea
                    name="preventive_curative_actions"
                    :label="__('cod.fields.preventive_curative_actions')"
                    :value="$cod->preventive_curative_actions"
                    :maxlength="$maxLength"
                    :rows="5"
                    required />
                <button type="submit" class="btn btn-hse">
                    <i class="bi bi-send" aria-hidden="true"></i> {{ __('cod.department_link.submit') }}
                </button>
            </form>

            <p class="form-text mt-3 mb-0">
                {{ __('cod.department_link.expires_at') }} {{ $formatDateTime($link->expires_at) }}
            </p>
        </section>
    </div>
@endsection
