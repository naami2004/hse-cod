@props([
    'locale' => null,
    'id' => 'localeSelect',
])

@php
    $locale = $locale ?? app()->getLocale();
    $action = \Illuminate\Support\Facades\Route::has('locale.switch') ? route('locale.switch') : url('/locale');
    $locales = [
        'fr' => __('ui.locale.fr'),
        'en' => __('ui.locale.en'),
        'ar' => __('ui.locale.ar'),
    ];
@endphp

<form method="POST" action="{{ $action }}" class="hse-locale-form">
    @csrf
    <div class="dropdown hse-locale-switcher">
        <button type="button" id="{{ $id }}" class="btn btn-sm hse-locale-toggle dropdown-toggle"
            data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false"
            aria-label="{{ __('ui.locale.label') }}: {{ $locales[$locale] ?? strtoupper($locale) }}"
            title="{{ $locales[$locale] ?? strtoupper($locale) }}">
            {{ strtoupper($locale) }}
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            @foreach ($locales as $code => $label)
                <li>
                    <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}"
                        class="dropdown-item d-flex align-items-center gap-2"
                        role="menuitemradio" aria-checked="{{ $locale === $code ? 'true' : 'false' }}">
                        <span>{{ $label }}</span>
                        <i class="bi bi-check2 ms-auto hse-locale-check" aria-hidden="true"></i>
                    </button>
                </li>
            @endforeach
        </ul>
    </div>
</form>
