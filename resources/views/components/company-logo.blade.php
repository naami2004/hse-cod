@props(['class' => 'hse-brand__logo', 'size' => 36])
@php($companyLogoUrl = \App\Models\AppSetting::companyLogoUrl())
<img src="{{ $companyLogoUrl ?? asset('images/company-logo.svg') }}" alt="" width="{{ $size }}" height="{{ $size }}" class="{{ $class }}">
