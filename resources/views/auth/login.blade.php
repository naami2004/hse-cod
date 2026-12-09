@extends('layouts.guest')

@section('title', __('auth.login.meta_title'))

@section('content')
    <div class="hse-login">
        <div class="hse-login__card">
            <section class="hse-login__aside" aria-labelledby="login-brand-title">
                <p class="hse-login__company">{{ \App\Support\Branding::company() }}</p>
                <h1 class="hse-login__brand-title" id="login-brand-title">{{ __('auth.login.brand_title') }}</h1>
                <p class="hse-login__brand-text">{{ __('auth.login.brand_text', ['company' => \App\Support\Branding::company(), 'app' => \App\Support\Branding::appName()]) }}</p>

                <div class="hse-login__anonymous">
                    <p class="hse-login__anonymous-title">{{ __('auth.login.anonymous_title') }}</p>
                    <p class="hse-login__anonymous-text">{{ __('auth.login.anonymous_text') }}</p>
                    <a class="btn btn-hse w-100" href="{{ \Illuminate\Support\Facades\Route::has('cods.create') ? route('cods.create') : url('/cods/create') }}">
                        <i class="bi bi-incognito" aria-hidden="true"></i>
                        {{ __('auth.login.anonymous_cta') }}
                    </a>
                </div>
            </section>

            <section class="hse-login__form" aria-labelledby="login-heading">
                <h2 class="hse-login__form-title" id="login-heading">{{ __('auth.login.title') }}</h2>
                <p class="hse-login__form-subtitle">{{ __('auth.login.subtitle', ['company' => \App\Support\Branding::company(), 'app' => \App\Support\Branding::appName()]) }}</p>

                <x-flash />

                @if ($errors->any())
                    <div class="alert alert-danger" role="alert" tabindex="-1" id="login-error-summary" data-error-summary>
                        <p class="hse-alert-title">
                            <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                            {{ __('auth.login.error_title') }}
                        </p>
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ \Illuminate\Support\Facades\Route::has('login.store') ? route('login.store') : url('/login') }}" data-submit-once>
                    @csrf

                    <x-form.input name="username" :label="__('auth.login.account', ['company' => \App\Support\Branding::company(), 'app' => \App\Support\Branding::appName()])" :help="__('auth.login.account_help', ['company' => \App\Support\Branding::company(), 'app' => \App\Support\Branding::appName()])"
                        :value="old('username')" autocomplete="username" :required="true" autofocus />

                    <x-form.input name="password" type="password" :label="__('auth.login.password')"
                        autocomplete="current-password" :required="true" />

                    <button class="btn btn-hse w-100 hse-login__submit" type="submit">
                        <span class="btn-label">{{ __('auth.login.submit') }}</span>
                        <span class="spinner-border spinner-border-sm ms-2 d-none" aria-hidden="true"></span>
                    </button>
                </form>

                <p class="hse-login__notice mb-0">
                    <i class="bi bi-lock" aria-hidden="true"></i>
                    {{ __('auth.login.notice', ['company' => \App\Support\Branding::company(), 'app' => \App\Support\Branding::appName()]) }}
                </p>
            </section>

            <p class="hse-login__slogan">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                <span>{{ __('auth.login.slogan') }}</span>
            </p>
        </div>
    </div>
@endsection
