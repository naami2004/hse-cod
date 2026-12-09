@props([
    'status' => null,
    'label' => null,
    'color' => null,
])

@php
    $colors = [
        'lance' => '#0d6efd',
        'en_cours' => '#fd7e14',
        'affectee' => '#6f42c1',
        'cloturee' => '#198754',
        'annulee' => '#dc3545',
    ];
    $resolvedColor = $color ?? ($status !== null ? ($colors[$status] ?? '#6c757d') : '#6c757d');
    $resolvedLabel = $label ?? ($status !== null ? __('cod.status.' . $status) : '');
@endphp

<span class="badge hse-badge" style="--hse-badge-color: {{ $resolvedColor }};">{{ $resolvedLabel }}</span>
