@extends('layouts.app')

@section('page-title', $title . ' — ' . __('admin.'.$definition['key']))

@section('content')
    <div class="hse-card">
        <form method="POST"
            action="{{ $item->exists ? route($resource.'.update', $item) : route($resource.'.store') }}">
            @csrf
            @if ($item->exists)
                @method('PUT')
            @endif

            @if ($definition['key'] === 'locations')
                <x-form.select name="site_id" :label="__('admin.common.site')" required
                    :placeholder="__('cod.form.select_placeholder')"
                    :selected="$item->site_id"
                    :options="$sites->mapWithKeys(fn ($site) => [$site->getKey() => $site->displayName()])->all()" />
            @endif

            <x-form.input name="code" :label="__('admin.common.code')" :value="$item->code" :maxlength="50" required />
            <x-form.input name="name_fr" :label="__('admin.common.name_fr')" :value="$item->name_fr" :maxlength="150" required />
            <x-form.input name="name_en" :label="__('admin.common.name_en')" :value="$item->name_en" :maxlength="150" />
            <x-form.input name="name_ar" :label="__('admin.common.name_ar')" :value="$item->name_ar" :maxlength="150" />

            @if ($definition['key'] === 'departments')
                <x-form.input name="notification_emails" :label="__('admin.common.notification_emails')"
                    :value="$item->notification_emails"
                    :help="__('admin.common.notification_emails_help')" :maxlength="2000" />
            @endif

            @if ($definition['key'] === 'cod_types')
                <x-form.input name="paper_case_code" :label="__('admin.common.paper_case_code')"
                    :value="$item->paper_case_code" :maxlength="20" />
            @endif

            <x-form.input name="sort_order" type="number" :label="__('admin.common.sort_order')"
                :value="$item->sort_order ?? 0" />

            <input type="hidden" name="is_active" value="0">
            <x-form.checkbox name="is_active" :label="__('admin.common.active')" :checked="(bool) $item->is_active" />

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-hse">{{ __('ui.common.save') }}</button>
                <a class="btn btn-hse-outline" href="{{ route($resource.'.index') }}">{{ __('ui.common.cancel') }}</a>
            </div>
        </form>
    </div>
@endsection
