@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'id' => null,
    'required' => false,
    'autocomplete' => null,
    'help' => null,
    'placeholder' => null,
    'maxlength' => null,
])

@php
    $id = $id ?? 'field-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name);
    $hasError = $errors->has($name);
    $describedBy = trim(($help ? $id . '-help ' : '') . ($hasError ? $id . '-error' : ''));
    $current = old($name, $value);
@endphp

<div class="mb-3">
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif

    <input type="{{ $type }}" name="{{ $name }}" id="{{ $id }}"
        value="{{ $type === 'password' ? '' : $current }}"
        @if ($required) required aria-required="true" @endif
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($maxlength) maxlength="{{ $maxlength }}" @endif
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->class(['form-control', 'is-invalid' => $hasError]) }}>

    @if ($help)
        <div id="{{ $id }}-help" class="form-text">{{ $help }}</div>
    @endif
    @error($name)
        <div id="{{ $id }}-error" class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</div>
