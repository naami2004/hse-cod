<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $cod->number }}</title>
    <style>
        body {
            font-family: {{ $rtl ? 'xbriyaz' : 'dejavusans' }};
            font-size: 9pt;
            color: #000000;
        }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }
        .header td { vertical-align: middle; }
        .header .logo { width: 26%; }
        .header .title { font-size: 15pt; font-weight: bold; color: #333333; text-align: center; }
        .header .number { font-size: 11pt; font-weight: bold; text-align: center; }
        .header .ref { width: 22%; font-size: 8pt; color: #666666; text-align: {{ $rtl ? 'left' : 'right' }}; }
        .band { margin-top: 6px; }
        .band td {
            border: 1px solid #1A8FD1;
            color: #1A8FD1;
            font-size: 9pt;
            text-align: center;
            padding: 5px 3px;
        }
        .band td.on { background-color: #1A8FD1; color: #FFFFFF; font-weight: bold; }
        .section-title {
            font-size: 10.5pt;
            font-weight: bold;
            margin-top: 9px;
            margin-bottom: 3px;
            padding-bottom: 2px;
            border-bottom: 1px solid #1A8FD1;
        }
        .field { border: 1px solid #BFBFBF; }
        .field .label { width: 30%; font-weight: bold; background-color: #F2F2F2; padding: 3px 4px; }
        .field .value { padding: 3px 4px; }
        .narrative .value { height: 48px; }
        .hse-head { background-color: #E4E4E4; font-weight: bold; font-size: 10pt; padding: 5px; }
        .hse .label { background-color: #E4E4E4; }
        .hse { border: 1px solid #E4E4E4; }
        .footer { font-size: 8pt; color: #666666; text-align: center; border-top: 1px solid #BFBFBF; padding-top: 4px; }
        .annex-title { font-size: 12pt; font-weight: bold; margin-bottom: 6px; }
        .annex-photo { margin-bottom: 10px; }
        .annex-photo .name { font-size: 8pt; color: #666666; }
    </style>
</head>
<body>
<htmlpagefooter name="card_footer">
    <div class="footer">
        {{ __('auth.login.slogan') }}<br>
        {{ __('cod.export.generated_at', ['date' => $generated_at]) }}
    </div>
</htmlpagefooter>
<sethtmlpagefooter name="card_footer" value="on" />

<table class="header" dir="ltr">
    <tr>
        <td class="logo">
            @if ($logo)
                <img src="{{ $logo['src'] }}" alt="{{ \App\Support\Branding::company() }}" width="{{ $logo['width'] }}mm" height="{{ $logo['height'] }}mm" style="width: {{ $logo['width'] }}mm; height: {{ $logo['height'] }}mm;">
            @endif
        </td>
        <td>
            <div class="title">{{ __('cod.show.card_title') }}</div>
            <div class="number">{{ __('cod.fields.number') }} : {{ $cod->number }}</div>
        </td>
        <td class="ref">
            {{ __('cod.fields.status') }} : {{ $cod->status?->displayName() }}<br>
            {{ __('cod.fields.created_at') }} : {{ $cod->created_at?->copy()->timezone(config('cod.display_timezone'))->format('d/m/Y') }}
        </td>
    </tr>
</table>

<table class="band">
    <tr>
        @foreach ($checkboxes as $code => $label)
            <td class="{{ $type_code === $code ? 'on' : '' }}">
                {{ __('cod.type.'.$code) }}
            </td>
        @endforeach
    </tr>
</table>

<div class="section-title">{{ __('cod.show.data_title') }}</div>
<table class="field">
    @foreach ($identity as $index => [$label, $value])
        @if ($index % 2 === 0)
            <tr>
        @endif
        <td class="label">{{ $label }}</td>
        <td class="value">{{ $value === null || $value === '' ? '—' : $value }}</td>
        @if ($index % 2 === 1 || $loop->last)
            </tr>
        @endif
    @endforeach
</table>

<div class="section-title">{{ __('cod.form.section_observation') }}</div>
<table class="field narrative">
    @foreach ($observation as [$label, $value])
        <tr>
            <td class="label">{{ $label }}</td>
            <td class="value">{{ $value === null || $value === '' ? '—' : $value }}</td>
        </tr>
    @endforeach
</table>

<div class="section-title">{{ __('cod.show.section_hse') }}</div>
<div class="hse-head">{{ __('cod.export.hse_block') }}</div>
<table class="field hse">
    @foreach ($hse as [$label, $value])
        <tr>
            <td class="label">{{ $label }}</td>
            <td class="value">{{ $value === null || $value === '' ? '—' : $value }}</td>
        </tr>
    @endforeach
</table>

<div class="section-title">{{ __('cod.show.section_closure') }}</div>
<table class="field">
    @foreach ($closure as [$label, $value])
        <tr>
            <td class="label">{{ $label }}</td>
            <td class="value">{{ $value === null || $value === '' ? '—' : $value }}</td>
        </tr>
    @endforeach
</table>

@if ($photos !== [])
    <pagebreak />
    <div class="annex-title">{{ __('cod.export.photos_annex') }}</div>
    @foreach ($photos as $index => $photo)
        <div class="annex-photo">
            <div class="name">{{ $index + 1 }}. {{ $photo['name'] }}</div>
            <img src="{{ $photo['path'] }}" style="max-width: 165mm; max-height: 110mm;">
        </div>
    @endforeach
@endif
</body>
</html>
