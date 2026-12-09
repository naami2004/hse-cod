@extends('layouts.guest')

@section('title', __('cod.submitted.title'))

@section('content')
    <div class="hse-card hse-submitted" role="status">
        <i class="bi bi-check-circle-fill hse-submitted__icon" aria-hidden="true"></i>
        <h1 class="hse-page-title hse-submitted__title">{{ __('cod.submitted.title') }}</h1>
        <p class="hse-submitted__text">{{ __('cod.submitted.text') }}</p>

        <p class="hse-submitted__number" dir="ltr">{{ $number }}</p>

        <p class="hse-submitted__note">
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            {{ __('cod.submitted.note') }}
        </p>

        <div class="hse-submitted__actions">
            <a class="btn btn-hse" href="{{ route('cods.create', ['anonymous' => 1]) }}">
                <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('cod.submitted.again') }}
            </a>
            @auth
                <a class="btn btn-hse-outline" href="{{ route('home') }}">
                    <i class="bi bi-house" aria-hidden="true"></i> {{ __('cod.submitted.home') }}
                </a>
            @else
                <a class="btn btn-hse-outline" href="{{ route('login') }}">
                    <i class="bi bi-box-arrow-in-right" aria-hidden="true"></i> {{ __('cod.submitted.login') }}
                </a>
            @endauth
        </div>
    </div>
@endsection
