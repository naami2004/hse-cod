@props([
    'name',
    'label' => null,
    'options' => [],
    'selected' => [],
    'help' => null,
    'required' => false,
])

@php
    $checkedValues = array_map('strval', (array) old($name, $selected ?? []));
    $baseId = 'field-' . preg_replace('/[^a-z0-9\-_]+/i', '-', $name);
@endphp

<fieldset class="mb-3">
    @if ($label)
        <legend class="form-label fs-6">{{ $label }}@if ($required)<span class="hse-required" aria-hidden="true">*</span>@endif</legend>
    @endif

    @foreach ($options as $optionValue => $optionLabel)
        @php $optionId = $baseId . '-' . $loop->index; @endphp
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="{{ $name }}[]" id="{{ $optionId }}"
                value="{{ $optionValue }}" @checked(in_array((string) $optionValue, $checkedValues, true))>
            <label class="form-check-label" for="{{ $optionId }}">{{ $optionLabel }}</label>
        </div>
    @endforeach

    @if ($help)
        <div class="form-text">{{ $help }}</div>
    @endif
    @error($name)
        <div class="invalid-feedback d-block">{{ $message }}</div>
    @enderror
</fieldset>
