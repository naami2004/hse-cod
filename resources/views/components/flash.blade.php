@php
    $messages = [];
    $variants = ['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info', 'status' => 'info'];
    foreach ($variants as $sessionKey => $variant) {
        $value = session($sessionKey);
        if (! $value) {
            continue;
        }
        foreach ((array) $value as $message) {
            $messages[] = ['variant' => $variant, 'message' => $message];
        }
    }
    $icons = [
        'success' => 'check-circle-fill',
        'danger' => 'exclamation-octagon-fill',
        'warning' => 'exclamation-triangle-fill',
        'info' => 'info-circle-fill',
    ];
@endphp

@if ($messages !== [])
    <div class="hse-flash-stack" aria-live="polite">
        @foreach ($messages as $flash)
            <div class="alert alert-{{ $flash['variant'] }} alert-dismissible fade show hse-flash" role="{{ in_array($flash['variant'], ['danger', 'warning'], true) ? 'alert' : 'status' }}">
                <i class="bi bi-{{ $icons[$flash['variant']] }} hse-flash__icon" aria-hidden="true"></i>
                <div class="hse-flash__text">{{ $flash['message'] }}</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('ui.flash.dismiss') }}"></button>
            </div>
        @endforeach
    </div>
@endif
