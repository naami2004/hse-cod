@props([
    'name',
    'label' => null,
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'id' => null,
    'required' => false,
    'help' => null,
])

@php
    $id = $id ?? 'field-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name);
    $hasError = $errors->has($name);
    $current = old($name, $selected);
    $describedBy = trim(($help ? $id . '-help ' : '') . ($hasError ? $id . '-error' : ''));
@endphp

<div class="mb-3">
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif

    <select name="{{ $name }}" id="{{ $id }}"
        @if ($required) required aria-required="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->class(['form-select', 'is-invalid' => $hasError]) }}>
        @if ($placeholder)
            <option value="" @selected($current === null || $current === '')>{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>

    @if ($help)
        <div id="{{ $id }}-help" class="form-text">{{ $help }}</div>
    @endif
    @error($name)
        <div id="{{ $id }}-error" class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>
