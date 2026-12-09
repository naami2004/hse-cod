@props([
    'name',
    'label' => null,
    'value' => null,
    'id' => null,
    'required' => false,
    'rows' => 4,
    'maxlength' => 300,
    'help' => null,
    'counter' => true,
])

@php
    $id = $id ?? 'field-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name);
    $hasError = $errors->has($name);
    $current = old($name, $value);
    $length = $current === null ? 0 : mb_strlen((string) $current);
    $describedBy = trim(($help ? $id . '-help ' : '') . ($counter ? $id . '-counter ' : '') . ($hasError ? $id . '-error' : ''));
@endphp

<div class="mb-3">
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif

    <textarea name="{{ $name }}" id="{{ $id }}" rows="{{ $rows }}"
        @if ($required) required aria-required="true" @endif
        @if ($maxlength) maxlength="{{ $maxlength }}" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->class(['form-control', 'is-invalid' => $hasError]) }}>{{ $current }}</textarea>

    <div class="hse-field-meta">
        @if ($help)
            <div id="{{ $id }}-help" class="form-text mb-0">{{ $help }}</div>
        @else
            <span></span>
        @endif
        @if ($counter && $maxlength)
            <div id="{{ $id }}-counter" class="form-text mb-0 hse-char-counter"
                data-counter-for="{{ $id }}"
                data-counter-template="{{ __('ui.a11y.counter', ['count' => ':count', 'max' => ':max']) }}"
                aria-live="polite">{{ __('ui.a11y.counter', ['count' => $length, 'max' => $maxlength]) }}</div>
        @endif
    </div>

    @error($name)
        <div id="{{ $id }}-error" class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>
