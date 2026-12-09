<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<body style="font-family: Arial, sans-serif; color: #212529; margin: 16px;">
    <h2 style="color: #1f3864;">{{ $companyName }} {{ $appName }}</h2>

    <p>{{ __('cod.notifications.department_assigned_line', ['number' => $cod->number, 'department' => $department->displayName()]) }}</p>

    <table cellpadding="6" cellspacing="0" style="border: 1px solid #c9d3e0; margin: 12px 0;">
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.notifications.cod_number') }}</strong></td><td>{{ $cod->number }}</td></tr>
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.notifications.cod_type') }}</strong></td><td>{{ $cod->type?->displayName() }}</td></tr>
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.notifications.cod_site') }}</strong></td><td>{{ $cod->site?->displayName() }}</td></tr>
        <tr><td style="background:#eef2f8;"><strong>{{ __('cod.fields.status') }}</strong></td><td>{{ $cod->status?->displayName() }}</td></tr>
    </table>

    @if ($linkUrl)
        <p><a href="{{ $linkUrl }}">{{ __('cod.notifications.department_link_line', ['url' => $linkUrl]) }}</a></p>
    @endif
    <p style="color:#595959; font-size: 12px;">{{ __('cod.notifications.footer', ['company' => $companyName, 'app' => $appName]) }}</p>
</body>
</html>
