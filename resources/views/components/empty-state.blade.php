@props([
    'icon' => 'inbox',
    'title' => null,
    'description' => null,
])

<div class="hse-empty" role="status">
    <i class="bi bi-{{ $icon }} hse-empty__icon" aria-hidden="true"></i>
    <p class="hse-empty__title">{{ $title ?? __('ui.common.no_results') }}</p>
    @if ($description)
        <p class="hse-empty__text">{{ $description }}</p>
    @endif
    @isset($action)
        <div class="mt-3">{{ $action }}</div>
    @endisset
</div>
