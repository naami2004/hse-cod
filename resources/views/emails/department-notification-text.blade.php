{{ $companyName }} {{ $appName }}
{{ __('cod.notifications.department_assigned_line', ['number' => $cod->number, 'department' => $department->displayName()]) }}

{{ __('cod.notifications.cod_number') }} : {{ $cod->number }}
{{ __('cod.notifications.cod_type') }} : {{ $cod->type?->displayName() }}
{{ __('cod.notifications.cod_site') }} : {{ $cod->site?->displayName() }}
{{ __('cod.fields.status') }} : {{ $cod->status?->displayName() }}
@if ($linkUrl)
{{ __('cod.notifications.department_link_line', ['url' => $linkUrl]) }}
@endif
{{ __('cod.notifications.footer', ['company' => $companyName, 'app' => $appName]) }}
