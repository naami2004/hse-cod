@extends('layouts.app')

@section('page-title', __('auth.profile.title'))
@section('page-subtitle', __('auth.profile.password.subtitle'))

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="hse-card">
            <h2 class="h4 mb-4">{{ __('auth.profile.password.heading') }}</h2>

            @if (session('status'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('status') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('ui.common.close') }}"></button>
                </div>
            @endif

            <form method="POST" action="{{ route('profile.password.update') }}">
                @csrf

                <div class="mb-3">
                    <label class="form-label" for="current_password">{{ __('auth.profile.password.current') }}</label>
                    <input type="password" class="form-control @error('current_password') is-invalid @enderror"
                        id="current_password" name="current_password" required autocomplete="current-password">
                    @error('current_password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password">{{ __('auth.profile.password.new') }}</label>
                    <input type="password" class="form-control @error('password') is-invalid @enderror"
                        id="password" name="password" required autocomplete="new-password"
                        aria-describedby="password-help @error('password') password-error @enderror">
                    <div id="password-help" class="form-text">{{ __('auth.profile.password.min_hint') }}</div>
                    @error('password')
                        <div id="password-error" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password_confirmation">{{ __('auth.profile.password.confirm') }}</label>
                    <input type="password" class="form-control"
                        id="password_confirmation" name="password_confirmation" required autocomplete="new-password">
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a class="btn btn-outline-secondary" href="{{ route('home') }}">{{ __('ui.common.cancel') }}</a>
                    <button type="submit" class="btn btn-hse">
                        {{ __('auth.profile.password.save') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
