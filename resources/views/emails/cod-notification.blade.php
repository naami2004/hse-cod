<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<body style="font-family: Arial, sans-serif; color: #212529; margin: 16px;">
    <h2 style="color: #1f3864;">{{ $companyName }} {{ $appName }}</h2>

    @if ($type === 'creator_status')
        <p>{{ __('cod.notifications.status_line', ['number' => $cod->number, 'from' => $fromLabel, 'to' => $toLabel]) }}</p>
    @elseif ($type === 'inspectors_created')
        <p>{{ __('cod.notifications.created_inspectors_line', ['number' => $cod->number]) }}</p>
    @elseif ($type === 'admins_closed')
        <p>{{ __('cod.notifications.closed_admins_line', ['number' => $cod->number]) }}</p>
    @elseif ($type === 'laureate_thanks')
        <p>{{ __('cod.notifications.laureate_thanks_line', ['winner' => $winnerName ?? $cod->observer_name, 'number' => $cod->number, 'period' => $periodLabel, 'rank' => $rankLabel]) }}</p>
    @else
        <p>{{ __('cod.notifications.created_creator_line', ['number' => $cod->number]) }}</p>
    @endif

    <table cellpadding="6" cellspacing="0" style="border: 1px solid #c9d3e0; margin: 12px 0;">
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.notifications.cod_number') }}</strong></td><td>{{ $cod->number }}</td></tr>
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.notifications.cod_type') }}</strong></td><td>{{ $cod->type?->displayName() }}</td></tr>
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.notifications.cod_site') }}</strong></td><td>{{ $cod->site?->displayName() }}</td></tr>
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.fields.status') }}</strong></td><td>{{ $cod->status?->displayName() }}</td></tr>
    </table>

    <p><a href="{{ $url }}">{{ __('cod.notifications.view_cod') }}</a> — {{ $url }}</p>
    <p style="color:#595959; font-size: 12px;">{{ __('cod.notifications.footer', ['company' => $companyName, 'app' => $appName]) }}</p>
</body>
</html>
