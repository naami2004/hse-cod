<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
@php($appJs = public_path('js/app.js'))
<script src="{{ asset('js/app.js') }}?v={{ is_file($appJs) ? filemtime($appJs) : 1 }}"></script>
@stack('scripts')
