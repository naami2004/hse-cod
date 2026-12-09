@props(['theme' => 'modern'])

@php
    $endpoint = \Illuminate\Support\Facades\Route::has('theme.switch') ? route('theme.switch') : null;
    $themes = [
        'classic' => ['icon' => 'palette', 'label' => __('ui.theme.classic')],
        'night' => ['icon' => 'moon-stars', 'label' => __('ui.theme.night')],
        'modern' => ['icon' => 'sun', 'label' => __('ui.theme.modern')],
        'mint' => ['icon' => 'droplet', 'label' => __('ui.theme.mint')],
        'dashdark' => ['icon' => 'stars', 'label' => __('ui.theme.dashdark')],
    ];
    $currentTheme = isset($themes[$theme]) ? $theme : 'modern';
@endphp

<div class="hse-theme-switcher dropdown" role="group" aria-label="{{ __('ui.theme.label') }}"
    @if ($endpoint) data-theme-endpoint="{{ $endpoint }}" @endif>
    <button type="button" class="btn hse-icon-btn hse-theme-btn dropdown-toggle" data-bs-toggle="dropdown"
        aria-haspopup="true" aria-expanded="false" aria-label="{{ __('ui.theme.label') }}"
        title="{{ $themes[$currentTheme]['label'] }}">
        <i class="bi bi-{{ $themes[$currentTheme]['icon'] }}" data-theme-current-icon aria-hidden="true"></i>
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        @foreach ($themes as $value => $meta)
            <li>
                <button type="button" class="dropdown-item d-flex align-items-center gap-2" data-theme-value="{{ $value }}"
                    data-theme-label="{{ $meta['label'] }}" role="menuitemradio"
                    aria-checked="{{ $currentTheme === $value ? 'true' : 'false' }}"
                    aria-pressed="{{ $currentTheme === $value ? 'true' : 'false' }}"
                    aria-label="{{ __('ui.theme.switch_to', ['theme' => $meta['label']]) }}">
                    <i class="bi bi-{{ $meta['icon'] }}" aria-hidden="true"></i>
                    <span>{{ $meta['label'] }}</span>
                    <i class="bi bi-check2 ms-auto hse-theme-check" aria-hidden="true"></i>
                </button>
            </li>
        @endforeach
    </ul>
</div>
