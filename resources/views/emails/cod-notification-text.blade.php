{{ $companyName }} {{ $appName }}
{{ $type === 'creator_status'
    ? __('cod.notifications.status_line', ['number' => $cod->number, 'from' => $fromLabel, 'to' => $toLabel])
    : ($type === 'inspectors_created'
        ? __('cod.notifications.created_inspectors_line', ['number' => $cod->number])
        : ($type === 'admins_closed'
            ? __('cod.notifications.closed_admins_line', ['number' => $cod->number])
            : ($type === 'laureate_thanks'
                ? __('cod.notifications.laureate_thanks_line', ['winner' => $winnerName ?? $cod->observer_name, 'number' => $cod->number, 'period' => $periodLabel, 'rank' => $rankLabel])
                : __('cod.notifications.created_creator_line', ['number' => $cod->number])))) }}

{{ __('cod.notifications.cod_number') }} : {{ $cod->number }}
{{ __('cod.notifications.cod_type') }} : {{ $cod->type?->displayName() }}
{{ __('cod.notifications.cod_site') }} : {{ $cod->site?->displayName() }}
{{ __('cod.fields.status') }} : {{ $cod->status?->displayName() }}

{{ __('cod.notifications.view_cod') }} : {{ $url }}

{{ __('cod.notifications.footer', ['company' => $companyName, 'app' => $appName]) }}
