@props([
    'name',
    'label',
    'value' => '1',
    'checked' => false,
    'help' => null,
    'id' => null,
])

@php
    $id = $id ?? 'field-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name . '-' . $value);
    $isChecked = (bool) old($name, $checked);
    $describedBy = trim(($help ? $id . '-help ' : '') . ($errors->has($name) ? $id . '-error' : ''));
@endphp

<div class="form-check mb-3">
    <input type="checkbox" name="{{ $name }}" id="{{ $id }}" value="{{ $value }}"
        @checked($isChecked)
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->class(['form-check-input', 'is-invalid' => $errors->has($name)]) }}>
    <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
    @if ($help)
        <div id="{{ $id }}-help" class="form-text">{{ $help }}</div>
    @endif
    @error($name)
        <div id="{{ $id }}-error" class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>
