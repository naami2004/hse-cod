@extends('layouts.guest')

@section('title', __('setup.token.title'))

@section('content')
    <div class="hse-login">
        <div class="hse-card" style="max-width: 28rem; margin-inline: auto;">
            <section aria-labelledby="setup-token-heading">
                <h1 id="setup-token-heading">{{ __('setup.token.title') }}</h1>
                <p>{{ __('setup.token.help') }}</p>

                <x-flash />

                @if ($errors->any())
                    <div class="alert alert-danger" role="alert" tabindex="-1" data-error-summary>
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($tokenUnavailable ?? false)
                    <div class="alert alert-warning" role="alert">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        {{ __('setup.token_unavailable') }}
                    </div>
                @else
                    <form method="POST" action="{{ \Illuminate\Support\Facades\Route::has('setup.token') ? route('setup.token') : url('/setup/token') }}" data-submit-once>
                        @csrf

                        <x-form.input name="token" type="password" :label="__('setup.token.label')"
                            autocomplete="off" autofocus :required="true" />

                        <button class="btn btn-hse w-100" type="submit">
                            <span class="btn-label">{{ __('setup.token.submit') }}</span>
                            <span class="spinner-border spinner-border-sm ms-2 d-none" aria-hidden="true"></span>
                        </button>
                    </form>
                @endif
            </section>
        </div>
    </div>
@endsection
