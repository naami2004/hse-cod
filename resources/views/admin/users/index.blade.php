@extends('layouts.app')

@section('page-title', $title)
@section('page-subtitle', __('admin.users_page.subtitle'))

@section('content')
    <form method="GET" action="{{ route('admin.users.index') }}" class="hse-card mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-8">
                <label class="form-label" for="admin-user-search">{{ __('admin.common.search') }}</label>
                <input type="search" class="form-control" id="admin-user-search" name="q"
                    value="{{ $search }}" placeholder="{{ __('admin.users_page.search_placeholder') }}">
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-hse">
                    <i class="bi bi-search" aria-hidden="true"></i> {{ __('admin.common.search') }}
                </button>
                <a class="btn btn-hse-outline" href="{{ route('admin.users.index') }}">{{ __('ui.common.reset') }}</a>
            </div>
        </div>
    </form>

    @if ($errors->has('user'))
        <div class="alert alert-danger" role="alert">{{ $errors->first('user') }}</div>
    @endif

    <div class="d-flex justify-content-end mb-3">
        <a class="btn btn-hse" href="{{ route('admin.users.local-inspectors.create') }}">
            <i class="bi bi-person-plus" aria-hidden="true"></i> {{ __('admin.users_page.add_local_inspector') }}
        </a>
    </div>

    <div class="hse-card">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th scope="col">{{ __('admin.users_page.name') }}</th>
                        <th scope="col">{{ __('admin.users_page.username') }}</th>
                        <th scope="col">{{ __('admin.users_page.department') }}</th>
                        <th scope="col">{{ __('admin.users_page.role') }}</th>
                        <th scope="col">{{ __('admin.users_page.status') }}</th>
                        <th scope="col" class="text-end">{{ __('admin.common.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr>
                            <td>
                                <span class="fw-semibold">{{ $user->display_name }}</span>
                                @if ($user->is_local_admin)
                                    <span class="badge text-bg-dark ms-1">{{ __('admin.users_page.local_admin') }}</span>
                                @endif
                                @if ($user->isLocalInspector())
                                    <span class="badge text-bg-info ms-1">{{ __('admin.users_page.local_inspector') }}</span>
                                @endif
                                @if ($user->email)
                                    <div class="small text-body-secondary">{{ $user->email }}</div>
                                @endif
                            </td>
                            <td>{{ $user->username }}</td>
                            <td>{{ $user->department?->displayName() ?? __('admin.common.not_set') }}</td>
                            <td>{{ __('ui.header.role_'.$user->role->value) }}</td>
                            <td>
                                <span class="badge {{ $user->is_active ? 'text-bg-success' : 'text-bg-secondary' }}">
                                    {{ $user->is_active ? __('admin.common.active') : __('admin.common.inactive') }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-column gap-1 align-items-end">
                                    @if (! $user->is_local_admin && ! $user->is(auth()->user()))
                                        <form method="POST" action="{{ route('admin.users.active', $user) }}"
                                            onsubmit="return confirm('{{ $user->is_active ? __('admin.users_page.confirm_disable') : __('admin.users_page.confirm_enable') }}');">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn btn-sm {{ $user->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}">
                                                {{ $user->is_active ? __('admin.users_page.disable') : __('admin.users_page.enable') }}
                                            </button>
                                        </form>
                                    @else
                                        <span class="small text-body-secondary">{{ __('admin.users_page.protected') }}</span>
                                    @endif
                                    @if ($user->isLocalInspector())
                                        <a class="btn btn-sm btn-hse-outline" href="{{ route('admin.users.password-reset.edit', $user) }}">
                                            <i class="bi bi-key" aria-hidden="true"></i> {{ __('admin.users_page.reset_password') }}
                                        </a>
                                        <form method="POST" action="{{ route('admin.users.local-inspectors.destroy', $user) }}"
                                            onsubmit="return confirm('{{ __('admin.users_page.confirm_delete_local_inspector') }}');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="bi bi-trash" aria-hidden="true"></i> {{ __('admin.users_page.delete') }}
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-body-secondary">{{ __('admin.common.no_results') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">
        <x-pagination :paginator="$users" />
    </div>
@endsection
