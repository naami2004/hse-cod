@extends('layouts.guest')

@section('title', __('setup.title'))

@section('content')
    @php
        $steps = [
            'admin' => __('setup.step_admin'),
            'company' => __('setup.step_company'),
            'ad' => __('setup.step_ad'),
            'network' => __('setup.step_network'),
            'smtp' => __('setup.step_smtp'),
            'summary' => __('setup.step_summary'),
        ];
        $stepKeys = array_keys($steps);
        $currentStep = isset($steps[$step]) ? $step : 'admin';
        $currentIndex = array_search($currentStep, $stepKeys, true);
        $previousStep = $currentIndex > 0 ? $stepKeys[$currentIndex - 1] : null;

        $draftData = $draft ?? [];
        if (is_object($draftData)) {
            $draftData = (array) $draftData;
        }
        $get = function (array $paths, $default = null) use ($draftData) {
            foreach ($paths as $path) {
                $current = $draftData;
                $found = true;
                foreach (explode('.', $path) as $segment) {
                    if (is_array($current) && array_key_exists($segment, $current)) {
                        $current = $current[$segment];
                    } elseif (is_object($current) && isset($current->{$segment})) {
                        $current = $current->{$segment};
                    } else {
                        $found = false;
                        break;
                    }
                }
                if ($found && $current !== null && $current !== '') {
                    return $current;
                }
            }
            return $default;
        };
        $display = function ($value) {
            if (is_array($value) || is_object($value)) {
                return '—';
            }
            return ($value === null || $value === '' || $value === false) ? '—' : $value;
        };
        $truthy = function ($value) {
            return $value === true || $value === 1 || $value === '1' || $value === 'on' || $value === 'yes';
        };

        $adEnabled = $truthy(old('ad_enabled', $get(['ad_enabled', 'ad.ad_enabled', 'ad.enabled'], false)));
        $networkMode = (string) old('mode', $get(['network.mode', 'mode', 'network_mode'], 'http'));
        $certSource = (string) old('cert_source', $get(['cert_source', 'network.cert_source'], 'upload'));
        $redirectHttp = $truthy(old('redirect_http', $get(['redirect_http', 'network.redirect_http', 'network.redirect'], false)));
        $adModeLabels = [
            'none' => __('setup.ad.mode_none'),
            'starttls' => __('setup.ad.mode_starttls'),
            'ldaps' => __('setup.ad.mode_ldaps'),
        ];
        $smtpEncLabels = [
            'none' => __('setup.smtp.enc_none'),
            'tls' => __('setup.smtp.enc_tls'),
            'ssl' => __('setup.smtp.enc_ssl'),
        ];
    @endphp

    <div class="hse-form-page w-100" style="max-width: 44rem;">
        <header class="hse-form-page__header">
            <h1>{{ __('setup.title') }}</h1>
            <p class="hse-page-subtitle">{{ __('setup.subtitle') }}</p>
            <p class="mb-2">{{ __('setup.step_of', ['n' => $currentIndex + 1]) }}</p>

            <ol class="d-flex flex-wrap gap-2 list-unstyled mb-0" aria-label="{{ __('setup.title') }}">
                @foreach ($steps as $key => $label)
                    @php $index = $loop->index; @endphp
                    <li>
                        @if ($key === $currentStep)
                            <span class="badge text-bg-primary" aria-current="step">
                                {{ $label }}
                            </span>
                        @elseif ($index < $currentIndex)
                            <span class="badge text-bg-success">
                                <i class="bi bi-check2" aria-hidden="true"></i>
                                {{ $label }}
                            </span>
                        @else
                            <span class="badge text-bg-secondary">{{ $label }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>
        </header>

        <div class="hse-card">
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

            @if ($previousStep)
                <p class="mb-3">
                    <a class="btn btn-outline-secondary" href="{{ route('setup.step.show', $previousStep) }}">
                        <i class="bi bi-arrow-left" aria-hidden="true"></i>
                        {{ __('setup.back') }}
                    </a>
                </p>
            @endif

            @if ($currentStep === 'summary')
                <section aria-labelledby="setup-summary-heading">
                    <h2 id="setup-summary-heading">{{ __('setup.summary.title') }}</h2>

                    <dl class="row mb-0">
                        <dt class="col-sm-4">{{ __('setup.company.title') }}</dt>
                        <dd class="col-sm-8">{{ $display($get(['company.company_name', 'company_name', 'company.name'])) }}</dd>

                        <dt class="col-sm-4">{{ __('setup.summary.app_name') }}</dt>
                        <dd class="col-sm-8">{{ $display($get(['app_name', 'company.app_name'])) }}</dd>

                        <dt class="col-sm-4">{{ __('setup.summary.admin_user') }}</dt>
                        <dd class="col-sm-8">
                            {{ $display($get(['admin_username', 'admin.username', 'username'])) }}
                            @if ($get(['admin.password_hash', 'admin_password', 'admin.password']))
                                <span class="text-break"> — {{ __('setup.summary.masked') }}</span>
                            @endif
                        </dd>

                        <dt class="col-sm-4">{{ __('setup.summary.ad') }}</dt>
                        <dd class="col-sm-8">
                            @if ($truthy($get(['ad_enabled', 'ad.ad_enabled', 'ad.enabled'], false)))
                                {{ $display($get(['ad_dc_hosts', 'ad.hosts', 'ad.dc_hosts'])) }}
                                — {{ $display($get(['ad_port', 'ad.port'])) }}
                                — {{ $display($adModeLabels[(string) $get(['ad_security_mode', 'ad.mode', 'ad.security_mode'], '')] ?? $get(['ad_security_mode', 'ad.mode', 'ad.security_mode'])) }}
                                @if ($get(['ad_base_dn', 'ad.base_dn']))
                                    <br>{{ $display($get(['ad_base_dn', 'ad.base_dn'])) }}
                                @endif
                                @if ($get(['ad_bind_dn', 'ad.bind_dn']))
                                    <br>{{ $display($get(['ad_bind_dn', 'ad.bind_dn'])) }}
                                @endif
                                @if ($get(['ad_group_users', 'ad.groups.users', 'ad.group_users']))
                                    <br>{{ $display($get(['ad_group_users', 'ad.groups.users'])) }}
                                @endif
                                @if ($get(['ad_group_inspectors', 'ad.groups.inspectors', 'ad.group_inspectors']))
                                    <br>{{ $display($get(['ad_group_inspectors', 'ad.groups.inspectors'])) }}
                                @endif
                                @if ($get(['ad_group_admins', 'ad.groups.admins', 'ad.group_admins']))
                                    <br>{{ $display($get(['ad_group_admins', 'ad.groups.admins'])) }}
                                @endif
                                @if ($get(['ad.ad_bind_password_encrypted', 'ad_bind_password', 'ad.bind_password']))
                                    <br>{{ __('setup.summary.masked') }}
                                @endif
                            @else
                                —
                            @endif
                        </dd>

                        <dt class="col-sm-4">{{ __('setup.summary.network') }}</dt>
                        <dd class="col-sm-8">
                            {{ $networkMode === 'https' ? __('setup.network.mode_https') : __('setup.network.mode_http') }}
                            — {{ $display($get(['app_fqdn', 'network.app_fqdn', 'ad_app_fqdn', 'ad.app_fqdn'])) }}
                            @if ($networkMode === 'https')
                                <br>{{ __('setup.network.redirect_http') }}:
                                {{ $redirectHttp ? __('ui.common.yes') : __('ui.common.no') }}
                            @endif
                        </dd>

                        <dt class="col-sm-4">{{ __('setup.summary.smtp') }}</dt>
                        <dd class="col-sm-8">
                            @if ($get(['smtp_host', 'smtp.host']))
                                {{ $display($get(['smtp_host', 'smtp.host'])) }}
                                — {{ $display($get(['smtp_port', 'smtp.port'])) }}
                                — {{ $display($get(['smtp_from_address', 'smtp.from', 'smtp.from_address'])) }}
                                @if ($get(['smtp.smtp_password_encrypted', 'smtp_password', 'smtp.password']))
                                    <br>{{ __('setup.summary.masked') }}
                                @endif
                            @else
                                —
                            @endif
                        </dd>
                    </dl>
                </section>

                <form method="POST" action="{{ route('setup.complete') }}" enctype="multipart/form-data" data-submit-once class="mt-4">
                    @csrf

                    <x-form.checkbox name="confirm" :label="__('setup.summary.confirm_label')" required />

                    <div class="text-end">
                        <button class="btn btn-hse" type="submit">
                            <span class="btn-label">{{ __('setup.summary.complete_button') }}</span>
                            <span class="spinner-border spinner-border-sm ms-2 d-none" aria-hidden="true"></span>
                        </button>
                    </div>
                </form>
            @else
                <form method="POST" action="{{ route('setup.step.store', $currentStep) }}" enctype="multipart/form-data" data-submit-once>
                    @csrf

                    @if ($currentStep === 'admin')
                        <section aria-labelledby="setup-admin-heading">
                            <h2 id="setup-admin-heading">{{ __('setup.admin.title') }}</h2>

                            <x-form.input name="username" :label="__('setup.admin.username')"
                                :help="__('setup.admin.username_help')"
                                :value="$get(['admin_username', 'admin.username', 'username'])"
                                autocomplete="username" :required="true" autofocus />

                            <x-form.input name="password" type="password" :label="__('setup.admin.password')"
                                :help="__('setup.admin.password_help')"
                                autocomplete="new-password" :required="true" />

                            <x-form.input name="password_confirmation" type="password" :label="__('setup.admin.password_confirmation')"
                                autocomplete="new-password" :required="true" />
                        </section>
                    @endif

                    @if ($currentStep === 'company')
                        <section aria-labelledby="setup-company-heading">
                            <h2 id="setup-company-heading">{{ __('setup.company.title') }}</h2>

                            <x-form.input name="company_name" :label="__('setup.company.name')"
                                :value="$get(['company.company_name', 'company_name', 'company.name'])" :required="true" autofocus />

                            <x-form.input name="app_name" :label="__('setup.company.app_name')"
                                :value="$get(['app_name', 'company.app_name'])" :required="true" />
                        </section>
                    @endif

                    @if ($currentStep === 'ad')
                        <section aria-labelledby="setup-ad-heading">
                            <h2 id="setup-ad-heading">{{ __('setup.ad.title') }}</h2>
                            <p>{{ __('setup.ad.help') }}</p>

                            <x-form.checkbox name="ad_enabled" :label="__('setup.ad.enabled')" :checked="$adEnabled"
                                data-wizard-toggle="ad-fields" data-wizard-targets="ad-fields" />

                            <div data-wizard-panel="ad-fields" @class(['d-none' => ! $adEnabled]) @if (! $adEnabled) hidden @endif>
                                <x-form.input name="dc_hosts" :label="__('setup.ad.dc_hosts')"
                                    :help="__('setup.ad.dc_hosts_help')"
                                    :value="$get(['ad_dc_hosts', 'ad.hosts', 'ad.dc_hosts'])" />

                                <x-form.input name="port" type="number" :label="__('setup.ad.port')"
                                    :value="$get(['ad_port', 'ad.port'], 636)" />

                                <x-form.select name="security_mode" :label="__('setup.ad.security_mode')"
                                    :options="[
                                        'none' => __('setup.ad.mode_none'),
                                        'starttls' => __('setup.ad.mode_starttls'),
                                        'ldaps' => __('setup.ad.mode_ldaps'),
                                    ]"
                                    :selected="$get(['ad_security_mode', 'ad.mode', 'ad.security_mode'], 'ldaps')" />

                                <x-form.input name="base_dn" :label="__('setup.ad.base_dn')"
                                    :value="$get(['ad_base_dn', 'ad.base_dn'])" />

                                <x-form.input name="user_filter" :label="__('setup.ad.user_filter')"
                                    :value="$get(['ad_user_filter', 'ad.user_filter'])"
                                    placeholder="(sAMAccountName=*)" />

                                <x-form.input name="bind_dn" :label="__('setup.ad.bind_dn')"
                                    :value="$get(['ad_bind_dn', 'ad.bind_dn'])" />

                                <x-form.input name="bind_password" type="password" :label="__('setup.ad.bind_password')"
                                    autocomplete="new-password" />

                                <x-form.input name="ca_cert" type="file" :label="__('setup.ad.ca_cert')"
                                    :help="__('setup.ad.ca_help')" accept=".crt,.pem" />

                                <x-form.input name="realm" :label="__('setup.ad.realm')"
                                    :value="$get(['ad_realm', 'ad.realm'])" placeholder="COMPANY.LOCAL" />

                                <x-form.input name="netbios" :label="__('setup.ad.netbios')"
                                    :value="$get(['ad_netbios', 'ad.netbios'])" />

                                <x-form.input name="app_fqdn" :label="__('setup.ad.app_fqdn')"
                                    :value="$get(['ad_app_fqdn', 'ad.app_fqdn'])" />

                                <x-form.input name="group_users" :label="__('setup.ad.group_users')"
                                    :value="$get(['ad_group_users', 'ad.groups.users', 'ad.group_users'], 'HSE_App_Users')" />

                                <x-form.input name="group_inspectors" :label="__('setup.ad.group_inspectors')"
                                    :value="$get(['ad_group_inspectors', 'ad.groups.inspectors', 'ad.group_inspectors'], 'HSE_App_Inspectors')" />

                                <x-form.input name="group_admins" :label="__('setup.ad.group_admins')"
                                    :value="$get(['ad_group_admins', 'ad.groups.admins', 'ad.group_admins'], 'HSE_App_Admins')" />

                                <div class="alert alert-info" role="note">
                                    <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                                    {{ __('setup.ad.sso_note') }}
                                </div>

                                <div class="mb-3">
                                    <button type="submit" name="action" value="test-ad" class="btn btn-outline-secondary">
                                        <i class="bi bi-plug" aria-hidden="true"></i>
                                        {{ __('setup.ad.test_connection') }}
                                    </button>
                                </div>
                            </div>
                        </section>
                    @endif

                    @if ($currentStep === 'network')
                        <section aria-labelledby="setup-network-heading">
                            <h2 id="setup-network-heading">{{ __('setup.network.title') }}</h2>
                            <p>{{ __('setup.network.help') }}</p>

                            <fieldset class="mb-3">
                                <legend class="form-label">{{ __('setup.network.title') }} <span class="hse-required" aria-hidden="true">*</span></legend>
                                <div class="d-flex gap-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="mode" id="network-mode-http" value="http"
                                            @checked($networkMode !== 'https') required
                                            data-wizard-toggle="mode" data-wizard-targets="mode">
                                        <label class="form-check-label" for="network-mode-http">{{ __('setup.network.mode_http') }}</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="mode" id="network-mode-https" value="https"
                                            @checked($networkMode === 'https') required
                                            data-wizard-toggle="mode" data-wizard-targets="mode">
                                        <label class="form-check-label" for="network-mode-https">{{ __('setup.network.mode_https') }}</label>
                                    </div>
                                </div>
                                @error('mode')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </fieldset>

                            <x-form.input name="app_fqdn" :label="__('setup.network.app_fqdn')"
                                :value="$get(['app_fqdn', 'network.app_fqdn', 'ad_app_fqdn', 'ad.app_fqdn'])" autofocus />

                            <div data-wizard-panel="mode" data-wizard-panel-value="https" @class(['d-none' => $networkMode !== 'https']) @if ($networkMode !== 'https') hidden @endif>
                                <fieldset class="mb-3">
                                    <legend class="form-label">{{ __('setup.network.cert_source') }}</legend>
                                    <div class="d-flex gap-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="cert_source" id="cert-source-upload" value="upload"
                                                @checked($certSource !== 'selfsigned')
                                                data-wizard-toggle="cert_source" data-wizard-targets="cert_source">
                                            <label class="form-check-label" for="cert-source-upload">{{ __('setup.network.cert_upload') }}</label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="cert_source" id="cert-source-selfsigned" value="selfsigned"
                                                @checked($certSource === 'selfsigned')
                                                data-wizard-toggle="cert_source" data-wizard-targets="cert_source">
                                            <label class="form-check-label" for="cert-source-selfsigned">{{ __('setup.network.cert_selfsigned') }}</label>
                                        </div>
                                    </div>
                                    @error('cert_source')
                                        <div class="invalid-feedback d-block">{{ $message }}</div>
                                    @enderror
                                </fieldset>

                                <div data-wizard-panel="cert_source" data-wizard-panel-value="upload" @class(['d-none' => $certSource === 'selfsigned']) @if ($certSource === 'selfsigned') hidden @endif>
                                    <x-form.input name="cert_file" type="file" :label="__('setup.network.cert_file')"
                                        accept=".pem,.crt,.key" />
                                    <x-form.input name="key_file" type="file" :label="__('setup.network.key_file')"
                                        accept=".pem,.crt,.key" />
                                </div>

                                <x-form.checkbox name="redirect_http" :label="__('setup.network.redirect_http')" :checked="$redirectHttp" />
                            </div>

                            <div class="alert alert-info" role="note">
                                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                                {{ __('setup.network.host_mapping_note') }}
                            </div>
                        </section>
                    @endif

                    @if ($currentStep === 'smtp')
                        <section aria-labelledby="setup-smtp-heading">
                            <h2 id="setup-smtp-heading">{{ __('setup.smtp.title') }}</h2>
                            <p>{{ __('setup.smtp.help') }}</p>

                            <x-form.input name="host" :label="__('setup.smtp.host')"
                                :value="$get(['smtp_host', 'smtp.host'])" autofocus />

                            <x-form.input name="port" type="number" :label="__('setup.smtp.port')"
                                :value="$get(['smtp_port', 'smtp.port'])" />

                            <x-form.select name="encryption" :label="__('setup.smtp.encryption')"
                                :options="[
                                    'none' => __('setup.smtp.enc_none'),
                                    'tls' => __('setup.smtp.enc_tls'),
                                    'ssl' => __('setup.smtp.enc_ssl'),
                                ]"
                                :selected="$get(['smtp_encryption', 'smtp.encryption', 'smtp.enc'], 'none')" />

                            <x-form.input name="username" :label="__('setup.smtp.username')"
                                :value="$get(['smtp_username', 'smtp.username'])" autocomplete="username" />

                            <x-form.input name="password" type="password" :label="__('setup.smtp.password')"
                                autocomplete="new-password" />

                            <x-form.input name="from_address" type="email" :label="__('setup.smtp.from_address')"
                                :value="$get(['smtp_from_address', 'smtp.from', 'smtp.from_address'])" />

                            <x-form.input name="from_name" :label="__('setup.smtp.from_name')"
                                :value="$get(['smtp_from_name', 'smtp.from_name'])" />

                            <x-form.input name="test_recipient" type="email" :label="__('setup.smtp.test_recipient')"
                                :value="old('test_recipient')" />

                            <div class="mb-3">
                                <button type="submit" name="action" value="test-mail" class="btn btn-outline-secondary">
                                    <i class="bi bi-envelope" aria-hidden="true"></i>
                                    {{ __('setup.smtp.test_button') }}
                                </button>
                            </div>
                        </section>
                    @endif

                    <div class="text-end">
                        <button class="btn btn-hse" type="submit">
                            <span class="btn-label">{{ __('setup.continue') }}</span>
                            <span class="spinner-border spinner-border-sm ms-2 d-none" aria-hidden="true"></span>
                        </button>
                    </div>
                </form>
            @endif
        </div>
    </div>
@endsection
