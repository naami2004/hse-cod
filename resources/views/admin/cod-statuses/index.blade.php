@extends('layouts.app')

@section('page-title', $title)
@section('page-subtitle', __('admin.cod_statuses_page.subtitle'))

@section('content')
    <div class="alert alert-info" role="status">{{ __('admin.cod_statuses_page.fixed_code') }}</div>

    @foreach ($statuses as $status)
        <div class="hse-card mb-3">
            <form method="POST" action="{{ route('admin.cod-statuses.update', $status) }}">
                @csrf
                @method('PUT')

                <div class="row g-2">
                    <div class="col-12 col-md-3">
                        <label class="form-label" for="status-code-{{ $status->getKey() }}">{{ __('admin.common.code') }}</label>
                        <input type="text" class="form-control" id="status-code-{{ $status->getKey() }}"
                            value="{{ $status->code }}" readonly>
                    </div>
                    <div class="col-12 col-md-3">
                        <x-form.input name="name_fr" :label="__('admin.common.name_fr')" :value="$status->name_fr" :maxlength="150" required />
                    </div>
                    <div class="col-12 col-md-3">
                        <x-form.input name="name_en" :label="__('admin.common.name_en')" :value="$status->name_en" :maxlength="150" />
                    </div>
                    <div class="col-12 col-md-3">
                        <x-form.input name="name_ar" :label="__('admin.common.name_ar')" :value="$status->name_ar" :maxlength="150" />
                    </div>
                </div>

                <div class="row g-2 align-items-end">
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="status-color-{{ $status->getKey() }}">{{ __('admin.cod_statuses_page.color') }}</label>
                        <input type="color" class="form-control form-control-color" id="status-color-{{ $status->getKey() }}"
                            name="color" value="{{ $status->color }}" required>
                    </div>
                    <div class="col-6 col-md-3">
                        <x-form.input name="sort_order" type="number" :label="__('admin.common.sort_order')"
                            :value="$status->sort_order" />
                    </div>
                    <div class="col-12 col-md-6">
                        <input type="hidden" name="is_active" value="0">
                        <x-form.checkbox name="is_active" :label="__('admin.common.active')" :checked="$status->is_active" />
                    </div>
                </div>

                <button type="submit" class="btn btn-hse">{{ __('ui.common.save') }}</button>
            </form>
        </div>
    @endforeach
@endsection
