@extends('layouts.app')

@section('page-title', $title)
@section('page-subtitle', __('admin.reference.subtitle'))

@section('page-actions')
    <a class="btn btn-hse" href="{{ route($resource.'.create') }}">
        <i class="bi bi-plus-lg" aria-hidden="true"></i> {{ __('admin.common.new') }}
    </a>
@endsection

@section('content')
    @if ($errors->has('delete'))
        <div class="alert alert-danger" role="alert">{{ $errors->first('delete') }}</div>
    @endif

    <div class="hse-card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        @foreach ($definition['columns'] as $column)
                            <th scope="col">{{ __('admin.common.'.$column) }}</th>
                        @endforeach
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            @foreach ($definition['columns'] as $column)
                                <td>
                                    @if ($column === 'is_active')
                                        <span class="badge {{ $item->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                                            {{ $item->is_active ? __('admin.common.active') : __('admin.common.inactive') }}
                                        </span>
                                    @elseif ($column === 'site_id')
                                        {{ $item->site?->displayName() ?? __('admin.common.not_set') }}
                                    @elseif ($column === 'name_fr')
                                        {{ $item->name_fr }}
                                    @elseif ($column === 'notification_emails')
                                        <span class="text-break">{{ $item->notification_emails ?: __('admin.common.not_set') }}</span>
                                    @else
                                        {{ $item->{$column} ?? __('admin.common.not_set') }}
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-end">
                                <a class="btn btn-sm btn-hse-outline" href="{{ route($resource.'.edit', $item) }}">
                                    {{ __('admin.common.edit') }}
                                </a>
                                <form method="POST" action="{{ route($resource.'.destroy', $item) }}" class="d-inline"
                                    onsubmit="return confirm('{{ __('admin.common.confirm_delete') }}');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        {{ __('admin.common.delete') }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($definition['columns']) + 1 }}" class="text-body-secondary">
                                {{ __('admin.common.no_results') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        <x-pagination :paginator="$items" />
    </div>
@endsection
