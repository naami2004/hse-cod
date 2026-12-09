@extends('layouts.app')

@section('page-title', __('admin.users_page.reset_password'))

@section('content')
    <div class="hse-card">
        <dl class="row mb-4">
            <dt class="col-sm-3">{{ __('admin.users_page.name') }}</dt>
            <dd class="col-sm-9">{{ $user->display_name }}</dd>

            <dt class="col-sm-3">{{ __('admin.users_page.username') }}</dt>
            <dd class="col-sm-9">{{ $user->username }}</dd>

            <dt class="col-sm-3">{{ __('admin.users_page.email') }}</dt>
            <dd class="col-sm-9">{{ $user->email }}</dd>
        </dl>

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.users.password-reset.update', $user) }}">
            @csrf

            <x-form.input name="password" type="password" :label="__('auth.profile.password.new')"
                autocomplete="new-password" :help="__('admin.users_page.password_help')" required />
            <x-form.input name="password_confirmation" type="password" :label="__('auth.profile.password.confirm')"
                autocomplete="new-password" required />

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-hse">{{ __('admin.users_page.reset_password') }}</button>
                <a class="btn btn-hse-outline" href="{{ route('admin.users.index') }}">{{ __('ui.common.cancel') }}</a>
            </div>
        </form>
    </div>
@endsection
