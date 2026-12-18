@extends('layouts.app')

@section('page-title', $title)
@section('page-subtitle', __('admin.settings_page.subtitle'))

@section('content')
    <div class="hse-card">
        <form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <x-form.input name="company_name"
                :label="__('admin.settings_page.company_name')"
                :value="$settings['company_name'] ?? ''"
                :maxlength="100" />

            <x-form.input name="app_name"
                :label="__('admin.settings_page.app_name')"
                :value="$settings['app_name'] ?? ''"
                :maxlength="100" />

            <x-form.input name="cod_number_pattern"
                :label="__('admin.settings_page.cod_number_pattern')"
                :value="$settings['cod_number_pattern'] ?? config('cod.number.pattern')"
                :maxlength="100"
                :help="__('admin.settings_page.pattern_help')"
                required />

            <x-form.select name="default_theme" :label="__('admin.settings_page.default_theme')" required
                :selected="$settings['default_theme'] ?? config('cod.ui.default_theme')"
                :options="collect($themes)->mapWithKeys(fn ($theme) => [$theme => __('ui.theme.'.$theme)])->all()" />

            <x-form.input name="department_link_ttl_days" type="number"
                :label="__('admin.settings_page.department_link_ttl_days')"
                :value="$settings['department_link_ttl_days'] ?? config('cod.department_link.ttl_days')"
                :help="__('admin.settings_page.department_link_ttl_help')"
                required />

            <h2 class="h5 mt-4">{{ __('admin.settings_page.notifications_title') }}</h2>
            <p class="form-text mb-3">{{ __('admin.settings_page.notifications_help') }}</p>

            @foreach ([
                \App\Models\AppSetting::KEY_NOTIFY_CREATOR => __('admin.settings_page.notify_creator'),
                \App\Models\AppSetting::KEY_NOTIFY_INSPECTORS => __('admin.settings_page.notify_inspectors'),
                \App\Models\AppSetting::KEY_NOTIFY_ADMINS => __('admin.settings_page.notify_admins'),
                \App\Models\AppSetting::KEY_NOTIFY_LAUREATE_THANKS => __('admin.settings_page.notify_laureate_thanks'),
            ] as $notifyKey => $notifyLabel)
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" role="switch"
                        id="settings-{{ $notifyKey }}" name="{{ $notifyKey }}" value="1"
                        @checked(($settings[$notifyKey] ?? '1') == '1')>
                    <label class="form-check-label" for="settings-{{ $notifyKey }}">{{ $notifyLabel }}</label>
                </div>
            @endforeach

            <h2 class="h5 mt-4">{{ __('admin.settings_page.syslog_title') }}</h2>

            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch"
                    id="settings-syslog_enabled" name="syslog_enabled" value="1"
                    @checked(($settings['syslog_enabled'] ?? '0') == '1')>
                <label class="form-check-label" for="settings-syslog_enabled">{{ __('admin.settings_page.syslog_enabled') }}</label>
            </div>
            @error('syslog_enabled')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror

            <x-form.input name="syslog_server"
                :label="__('admin.settings_page.syslog_server')"
                :value="$settings['syslog_server'] ?? ''"
                :maxlength="255"
                placeholder="192.168.1.10"
                :help="__('admin.settings_page.syslog_help')" />

            <div class="mb-3 mt-3">
                <label class="form-label" for="settings-logo">{{ __('admin.settings_page.company_logo') }}</label>
                <input type="file" class="form-control" id="settings-logo" name="company_logo"
                    accept="image/png,image/jpeg,image/webp">
                <div class="form-text">{{ __('admin.settings_page.logo_help') }}</div>
                @if ($logoUrl = \App\Models\AppSetting::companyLogoUrl())
                    <div class="mt-2 d-flex align-items-center gap-2">
                        <img src="{{ $logoUrl }}" alt="" width="48" height="48"
                            class="border rounded" style="object-fit: contain; background: #fff;">
                        <span class="small text-body-secondary">{{ __('admin.settings_page.current_logo') }} : {{ $settings['company_logo_path'] }}</span>
                    </div>
                @endif
                @error('company_logo')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <button type="submit" class="btn btn-hse">{{ __('ui.common.save') }}</button>
        </form>
    </div>
@endsection
