<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#FCA700">
@php
    $documentTitle = trim(strip_tags((string) $__env->yieldContent('title')));
    if ($documentTitle === '') {
        $documentTitle = trim(strip_tags((string) $__env->yieldContent('page-title')));
    }
@endphp
<title>{{ $documentTitle !== '' ? $documentTitle.' - ' : '' }}{{ \App\Support\Branding::fullName() }}</title>
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="alternate icon" href="{{ asset('images/company-logo.svg') }}" type="image/svg+xml">

{{-- Apply the stored theme before the first paint to avoid a colour flash. --}}
<script>
    (function () {
        try {
            var themes = ['classic', 'night', 'modern', 'mint', 'dashdark'];
            var stored = window.localStorage.getItem('hse.theme');
            if (themes.indexOf(stored) === -1) {
                var match = document.cookie.match(/(?:^|; )hse_theme=([^;]*)/);
                stored = match ? decodeURIComponent(match[1]) : null;
            }
            if (themes.indexOf(stored) !== -1) {
                document.documentElement.setAttribute('data-theme', stored);
            }
        } catch (error) {
            /* Storage unavailable: keep the server-rendered theme. */
        }
    })();
</script>

@if ($isRtl)
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.rtl.min.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/fonts/cairo.css') }}">
@else
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
@endif

<link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
@php($appCss = public_path('css/app.css'))
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ is_file($appCss) ? filemtime($appCss) : 1 }}">
