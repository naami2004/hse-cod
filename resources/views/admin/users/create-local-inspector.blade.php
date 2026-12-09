@extends('layouts.app')

@section('page-title', __('admin.users_page.add_local_inspector'))
@section('page-subtitle', __('admin.users_page.local_inspector_subtitle'))

@section('content')
    <div class="hse-card">
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.users.local-inspectors.store') }}">
            @csrf

            <x-form.input name="display_name" :label="__('admin.users_page.name')" required />
            <x-form.input name="username" :label="__('admin.users_page.username')" autocomplete="off" required />
            <x-form.input name="email" type="email" :label="__('admin.users_page.email')"
                autocomplete="email" :help="__('admin.users_page.local_inspector_email_help')" required />

            <div class="mb-3">
                <label class="form-label" for="department_id">{{ __('admin.users_page.department') }}</label>
                <select name="department_id" id="department_id"
                    class="form-select @error('department_id') is-invalid @enderror" @error('department_id') aria-invalid="true" aria-describedby="department_id-error" @enderror>
                    <option value="">{{ __('admin.common.not_set') }}</option>
                    @foreach ($departments as $department)
                        <option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->displayName() }}</option>
                    @endforeach
                </select>
                @error('department_id')
                    <div id="department_id-error" class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <x-form.input name="password" type="password" :label="__('auth.profile.password.new')"
                autocomplete="new-password" :help="__('admin.users_page.password_help')" required />
            <x-form.input name="password_confirmation" type="password" :label="__('auth.profile.password.confirm')"
                autocomplete="new-password" required />

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-hse">{{ __('admin.users_page.add_local_inspector') }}</button>
                <a class="btn btn-hse-outline" href="{{ route('admin.users.index') }}">{{ __('ui.common.cancel') }}</a>
            </div>
        </form>
    </div>
@endsection
