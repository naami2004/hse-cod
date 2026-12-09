@extends('layouts.app')

@section('page-title', __('cod_import.title'))
@section('page-subtitle', __('cod_import.subtitle'))

@section('content')
    <div class="hse-card mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <h2 class="h5 mb-2">{{ __('cod_import.upload_title') }}</h2>
                <p class="text-body-secondary mb-2">{{ __('cod_import.help') }}</p>
                <p class="text-body-secondary small mb-0">{{ __('cod_import.format_help') }}</p>
            </div>
            <a class="btn btn-hse-outline btn-sm" href="{{ route('admin.cod-import.template') }}">
                <i class="bi bi-download" aria-hidden="true"></i> {{ __('cod_import.download_template') }}
            </a>
        </div>

        <form method="POST" action="{{ route('admin.cod-import.preview') }}" enctype="multipart/form-data" class="mt-3">
            @csrf
            <div class="row g-3 align-items-end">
                <div class="col-12 col-lg-8">
                    <label class="form-label" for="cod-import-file">{{ __('cod_import.file_label') }}</label>
                    <input
                        id="cod-import-file"
                        name="file"
                        type="file"
                        class="form-control @error('file') is-invalid @enderror"
                        accept=".xlsx,.xls"
                        required
                    >
                    <div class="form-text">{{ __('cod_import.file_help') }}</div>
                    @error('file')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12 col-lg-4">
                    <button type="submit" class="btn btn-hse w-100">
                        <i class="bi bi-search" aria-hidden="true"></i> {{ __('cod_import.preview_button') }}
                    </button>
                </div>
            </div>
        </form>
    </div>

    @if (is_array($preview))
        <div class="hse-card mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                <div>
                    <h2 class="h5 mb-1">{{ __('cod_import.preview_title') }}</h2>
                    <p class="text-body-secondary mb-0">
                        {{ __('cod_import.preview_file', ['name' => $preview['original_name'] ?? '']) }}
                        · {{ __('cod_import.rows_count', ['count' => $preview['total_rows'] ?? 0]) }}
                    </p>
                </div>
                <span class="badge {{ ($preview['error_count'] ?? 0) > 0 ? 'text-bg-danger' : 'text-bg-success' }}">
                    {{ ($preview['error_count'] ?? 0) > 0
                        ? __('cod_import.status_invalid', ['count' => $preview['error_count'] ?? 0])
                        : __('cod_import.status_valid') }}
                </span>
            </div>

            @if (($preview['error_count'] ?? 0) > 0)
                <div class="alert alert-danger" role="alert">
                    <p class="fw-semibold mb-2">{{ __('cod_import.errors_title') }}</p>
                    <p class="mb-2">{{ __('cod_import.errors_help') }}</p>
                    <ul class="mb-0">
                        @foreach (($preview['errors'] ?? []) as $error)
                            <li>
                                {{ __('cod_import.error_row', ['row' => $error['row'] ?? 0]) }}:
                                {{ $error['message'] ?? '' }}
                            </li>
                        @endforeach
                    </ul>
                    @if (($preview['error_count'] ?? 0) > count($preview['errors'] ?? []))
                        <p class="mt-2 mb-0 small">
                            {{ __('cod_import.more_errors', ['count' => ($preview['error_count'] ?? 0) - count($preview['errors'] ?? [])]) }}
                        </p>
                    @endif
                </div>
            @else
                <div class="alert alert-success" role="status">
                    {{ __('cod_import.ready_help') }}
                </div>

                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('cod_import.row_number') }}</th>
                                <th scope="col">{{ __('cod.fields.number') }}</th>
                                <th scope="col">{{ __('cod.fields.type') }}</th>
                                <th scope="col">{{ __('cod.fields.status') }}</th>
                                <th scope="col">{{ __('cod.fields.site') }}</th>
                                <th scope="col">{{ __('cod.fields.observed_date') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (array_slice($preview['rows'] ?? [], 0, 50) as $row)
                                <tr>
                                    <td>{{ $row['excel_row'] ?? '' }}</td>
                                    <td class="fw-semibold">{{ $row['number'] ?? '' }}</td>
                                    <td>{{ $row['type'] ?? '' }}</td>
                                    <td>{{ $row['status'] ?? '' }}</td>
                                    <td>{{ $row['site'] ?? '' }}</td>
                                    <td>{{ $row['observed_date'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($preview['rows'] ?? []) > 50)
                    <p class="small text-body-secondary">{{ __('cod_import.preview_limit', ['shown' => 50, 'total' => count($preview['rows'] ?? [])]) }}</p>
                @endif

                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('admin.cod-import.confirm') }}">
                        @csrf
                        <button type="submit" class="btn btn-hse">
                            <i class="bi bi-check2-circle" aria-hidden="true"></i> {{ __('cod_import.confirm_button') }}
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.cod-import.cancel') }}">
                        @csrf
                        <button type="submit" class="btn btn-hse-outline">{{ __('cod_import.cancel_button') }}</button>
                    </form>
                </div>
            @endif
        </div>
    @endif
@endsection
