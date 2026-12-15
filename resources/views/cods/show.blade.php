@extends('layouts.app')

@php
    $timezone = (string) config('cod.display_timezone');
    $formatDate = fn ($date) => $date === null ? null : $date->copy()->timezone($timezone)->format('d/m/Y');
    $formatDateTime = fn ($date) => $date === null ? null : $date->copy()->timezone($timezone)->format('d/m/Y H:i');
    $statusCode = $cod->status?->code;
    $locationLabel = $cod->location?->displayName() ?? $cod->location_free_text;
    $observerLabel = $cod->is_anonymous ? __('cod.show.anonymous_observer') : $cod->observer_name;
    $field = fn ($label, $value, $wide = false) => [$label, $value, $wide];
    $identity = [
        $field(__('cod.fields.number'), $cod->number),
        $field(__('cod.fields.type'), $cod->type?->displayName()),
        $field(__('cod.fields.status'), $cod->status?->displayName()),
        $field(__('cod.fields.observed_date'), $formatDate($cod->observed_date)),
        $field(__('cod.fields.observed_time'), substr((string) $cod->observed_time, 0, 5)),
        $field(__('cod.fields.site'), $cod->site?->displayName()),
        $field(__('cod.fields.location'), $locationLabel),
        $field(__('cod.fields.observer_name'), $observerLabel),
        $field(__('cod.fields.observer_department'), $cod->observerDepartment?->displayName()),
        $field(__('cod.fields.observer_service'), $cod->observer_service),
        $field(__('cod.fields.hse_informed'), $cod->hse_informed ? __('ui.common.yes') : __('ui.common.no')),
        $field(__('cod.fields.created_at'), $formatDateTime($cod->created_at)),
    ];
    $observation = [
        $field(__('cod.fields.observation'), $cod->observation, true),
        $field(__('cod.fields.immediate_corrective_actions'), $cod->immediate_corrective_actions, true),
        $field(__('cod.fields.improvement_proposal'), $cod->improvement_proposal, true),
    ];
    $hse = [
        $field(__('cod.fields.responsible_department'), $cod->responsibleDepartment?->displayName()),
        $field(__('cod.fields.potential_risk_gte3'), $cod->potential_risk_gte3 === null
            ? __('cod.show.not_set')
            : ($cod->potential_risk_gte3 ? __('ui.common.yes') : __('ui.common.no'))),
        $field(__('cod.fields.reveil_report_number'), $cod->reveil_report_number),
        $field(__('cod.fields.other_case'), $cod->other_case ? __('ui.common.yes') : __('ui.common.no')),
        $field(__('cod.fields.preventive_curative_actions'), $cod->preventive_curative_actions, true),
        $field(__('cod.fields.other_case_details'), $cod->other_case_details, true),
    ];
@endphp

@section('title', __('cod.show.title', ['number' => $cod->number]))
@section('page-title', __('cod.show.title', ['number' => $cod->number]))
@section('page-subtitle', $cod->type?->displayName())

@section('page-actions')
    <div class="d-flex flex-wrap align-items-center gap-2">
        <x-badge :status="$statusCode" :label="$cod->status?->displayName()" :color="$cod->status?->color" />
        @if ($canExport)
            <a class="btn btn-hse-outline" href="{{ route('cods.export.pdf', $cod) }}">
                <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> {{ __('cod.list.export_pdf') }}
            </a>
            <a class="btn btn-hse-outline" href="{{ route('cods.export.docx', $cod) }}">
                <i class="bi bi-file-earmark-word" aria-hidden="true"></i> {{ __('cod.list.export_word') }}
            </a>
            <a class="btn btn-hse-outline" href="{{ route('cods.export.xlsx', ['number' => $cod->number]) }}">
                <i class="bi bi-file-earmark-excel" aria-hidden="true"></i> {{ __('cod.list.export_excel') }}
            </a>
        @endif
        @can('update', $cod)
            <a class="btn btn-hse-outline" href="{{ route('cods.edit', $cod) }}">
                <i class="bi bi-pencil-square" aria-hidden="true"></i> {{ __('ui.common.edit') }}
            </a>
        @endcan
        @can('delete', $cod)
            <form method="POST" action="{{ route('cods.destroy', $cod) }}" class="d-inline"
                onsubmit="return confirm('{{ __('cod.show.confirm_delete', ['number' => $cod->number]) }}');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-outline-danger">
                    <i class="bi bi-trash" aria-hidden="true"></i> {{ __('cod.show.delete') }}
                </button>
            </form>
        @endcan
        <a class="btn btn-hse-outline" href="{{ route('cods.index') }}">
            <i class="bi bi-arrow-left" aria-hidden="true"></i> {{ __('cod.show.back') }}
        </a>
    </div>
@endsection

@section('content')
    <div class="row g-3 g-lg-4">
        <div class="col-12 col-xl-8">
            <section class="hse-card hse-detail" aria-labelledby="cod-card-title">
                <h2 class="hse-card__title hse-detail__card-title" id="cod-card-title">
                    {{ __('cod.show.card_title') }}
                </h2>

                <h3 class="hse-detail__section-title">{{ __('cod.form.section_card') }}</h3>
                <dl class="hse-detail__grid">
                    @foreach ($identity as [$label, $value])
                        <div class="hse-detail__row">
                            <dt>{{ $label }}</dt>
                            <dd>{{ $value !== null && $value !== '' ? $value : __('cod.show.not_set') }}</dd>
                        </div>
                    @endforeach
                </dl>

                <h3 class="hse-detail__section-title">{{ __('cod.form.section_observation') }}</h3>
                <dl class="hse-detail__grid">
                    @foreach ($observation as [$label, $value, $wide])
                        <div class="hse-detail__row @if ($wide) hse-detail__row--wide @endif">
                            <dt>{{ $label }}</dt>
                            <dd class="hse-detail__text">{{ $value !== null && $value !== '' ? $value : __('cod.show.not_set') }}</dd>
                        </div>
                    @endforeach
                </dl>

                <h3 class="hse-detail__section-title">{{ __('cod.show.photos_title') }}</h3>
                @if ($cod->attachments->isEmpty())
                    <p class="text-body-secondary mb-0">{{ __('cod.show.no_photos') }}</p>
                @else
                    <ul class="hse-photo-grid list-unstyled mb-0">
                        @foreach ($cod->attachments as $attachment)
                            <li>
                                <button type="button" class="hse-photo-grid__item" data-photo-open
                                    data-photo-src="{{ route('cods.attachments.show', [$cod, $attachment]) }}"
                                    data-photo-alt="{{ __('cod.show.photo_alt', ['index' => $loop->iteration, 'number' => $cod->number]) }}"
                                    aria-label="{{ __('cod.show.photo_open', ['index' => $loop->iteration]) }}">
                                    <img src="{{ route('cods.attachments.show', [$cod, $attachment]) }}"
                                        alt="{{ __('cod.show.photo_alt', ['index' => $loop->iteration, 'number' => $cod->number]) }}"
                                        loading="lazy" decoding="async">
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Internal HSE files: separate card after the observer photos,
                 before the internal comments. Rendered only for users allowed
                 by CodPolicy::viewInternalAttachments (admin / HSE inspector);
                 completely absent for everyone else. --}}
            @can('viewInternalAttachments', $cod)
                @php
                    $internalFiles = $internalAttachments ?? collect();
                    $canAddInternalFile = $canAddInternalAttachment
                        ?? (auth()->user()?->can('addInternalAttachment', $cod) ?? false);
                    $canDeleteInternalFiles = $canDeleteInternalAttachments
                        ?? (auth()->user()?->can('deleteInternalAttachment', $cod) ?? false);
                    $internalAttachmentAddedAtMap = $internalAttachmentAddedAt ?? [];
                    $internalAttachmentUploadedByMap = $internalAttachmentUploadedBy ?? [];
                @endphp
                <section class="hse-card mt-3 mt-lg-4" aria-labelledby="internal-files-title">
                    <h2 class="hse-card__title" id="internal-files-title" tabindex="-1">
                        {{ __('cod.internal_files.title') }}
                    </h2>
                    <p class="text-body-secondary">{{ __('cod.internal_files.intro') }}</p>

                    @if ($internalFiles->isEmpty())
                        <p class="text-body-secondary mb-0">{{ __('cod.internal_files.empty') }}</p>
                    @else
                        <ul class="list-group list-group-flush mb-0">
                            @foreach ($internalFiles as $internalFile)
                                @php
                                    $internalFileUploadedBy = $internalAttachmentUploadedByMap[$internalFile->getKey()] ?? null;
                                    $internalFileAddedAt = $internalAttachmentAddedAtMap[$internalFile->getKey()] ?? null;
                                    $internalFileAddedAtDate = $internalFileAddedAt === null ? null
                                        : ($internalFileAddedAt instanceof \DateTimeInterface
                                            ? $internalFileAddedAt
                                            : \Illuminate\Support\Carbon::parse((string) $internalFileAddedAt));
                                @endphp
                                <li class="list-group-item d-flex flex-wrap align-items-center gap-2 px-0">
                                    <span class="flex-grow-1 text-break min-w-0">
                                        <a class="hse-filename-link fw-semibold"
                                            href="{{ route('cods.internal-attachments.download', [$cod, $internalFile]) }}"
                                            aria-label="{{ __('cod.internal_files.download_file', ['filename' => $internalFile->original_name]) }}"><bdi>{{ $internalFile->original_name }}</bdi></a>
                                        @if ($internalFileAddedAtDate !== null)
                                            <span class="ms-1" aria-hidden="true">-></span>
                                            <time class="ms-1 text-body-secondary" datetime="{{ $internalFileAddedAtDate->toIso8601String() }}">{{ $formatDateTime($internalFileAddedAtDate) }}</time>
                                        @endif
                                        @if ($internalFileUploadedBy !== null && $internalFileUploadedBy !== '')
                                            <span class="ms-1" aria-hidden="true">·</span>
                                            <span class="ms-1 text-body-secondary">{{ $internalFileUploadedBy }}</span>
                                        @endif
                                    </span>
                                    <a class="btn btn-hse-outline" href="{{ route('cods.internal-attachments.download', [$cod, $internalFile]) }}"
                                        aria-label="{{ __('cod.internal_files.download_file', ['filename' => $internalFile->original_name]) }}">
                                        <i class="bi bi-download" aria-hidden="true"></i> {{ __('ui.common.download') }}
                                    </a>
                                    @if ($canDeleteInternalFiles)
                                        <button type="button" class="btn btn-outline-danger"
                                            data-internal-attachment-delete-open
                                            data-delete-url="{{ route('cods.internal-attachments.destroy', [$cod, $internalFile]) }}"
                                            data-confirm-body="{{ __('cod.internal_files.confirm_body', ['filename' => $internalFile->original_name, 'number' => $cod->number]) }}"
                                            aria-label="{{ __('cod.internal_files.delete_file', ['filename' => $internalFile->original_name]) }}">
                                            <i class="bi bi-trash" aria-hidden="true"></i> {{ __('ui.common.delete') }}
                                        </button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($canAddInternalFile)
                        <form method="POST" action="{{ route('cods.internal-attachments.store', $cod) }}"
                            enctype="multipart/form-data" class="mt-3">
                            @csrf
                            <div class="mb-3">
                                <label class="form-label" for="internal-attachment-file">
                                    {{ __('cod.internal_files.file_label') }}
                                </label>
                                <input type="file" name="file" id="internal-attachment-file"
                                    class="form-control @error('file') is-invalid @enderror"
                                    accept=".pdf,.docx,.xlsx,.png,.jpg,.jpeg"
                                    aria-describedby="internal-attachment-file-help @error('file') internal-attachment-file-error @enderror"
                                    @error('file') aria-invalid="true" @enderror
                                    @if ($errors->has('file')) autofocus @endif>
                                <div id="internal-attachment-file-help" class="form-text">
                                    {{ __('cod.internal_files.allowed_hint') }}
                                </div>
                                @error('file')
                                    <div id="internal-attachment-file-error" class="invalid-feedback d-block">
                                        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i> {{ $message }}
                                    </div>
                                @enderror
                            </div>
                            <button type="submit" class="btn btn-hse">
                                <i class="bi bi-upload" aria-hidden="true"></i> {{ __('cod.internal_files.submit') }}
                            </button>
                        </form>
                    @endif

                </section>

                @include('cods.partials.internal-attachment-delete-modal')
            @endcan

            @if ($comments !== null)
                <section class="hse-card mt-3 mt-lg-4" aria-labelledby="comments-title">
                    <h2 class="hse-card__title" id="comments-title">{{ __('cod.show.comments_title') }}</h2>

                    @if ($comments->isEmpty())
                        <p class="text-body-secondary mb-0">{{ __('cod.show.no_comments') }}</p>
                    @else
                        <ol class="hse-comments list-unstyled mb-0">
                            @foreach ($comments as $comment)
                                <li class="hse-comments__item">
                                    <p class="hse-comments__meta">
                                        <span class="fw-semibold">{{ $comment->user?->display_name }}</span>
                                        <time datetime="{{ $comment->created_at?->toIso8601String() }}">{{ $formatDateTime($comment->created_at) }}</time>
                                    </p>
                                    <p class="hse-comments__body mb-0">{{ $comment->body }}</p>
                                </li>
                            @endforeach
                        </ol>
                    @endif

                    @if ($canComment)
                        <form method="POST" action="{{ route('cods.comments.store', $cod) }}" class="mt-3">
                            @csrf
                            <x-form.textarea name="body" :label="__('cod.show.comment_label')" :maxlength="5000" :rows="3" :counter="false" required />
                            <button type="submit" class="btn btn-hse">
                                <i class="bi bi-chat-left-text" aria-hidden="true"></i> {{ __('cod.show.comment_submit') }}
                            </button>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <div class="col-12 col-xl-4">
            @if ($privileged)
                <section class="hse-card mb-3" aria-labelledby="hse-actions-title">
                    <h2 class="hse-card__title" id="hse-actions-title">{{ __('cod.show.section_hse') }}</h2>
                    <dl class="hse-detail__grid">
                        @foreach ($hse as [$label, $value, $wide])
                            <div class="hse-detail__row @if ($wide) hse-detail__row--wide @endif">
                                <dt>{{ $label }}</dt>
                                <dd class="hse-detail__text">{{ $value !== null && $value !== '' ? $value : __('cod.show.not_set') }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif

            @if ($privileged)
                <section class="hse-card mb-3" aria-labelledby="hse-workflow-title">
                    <h2 class="hse-card__title" id="hse-workflow-title">{{ __('cod.workflow.title') }}</h2>

                    @if ($canTransition && count($transitions) > 0)
                        <details class="hse-workflow">
                            <summary>{{ __('cod.workflow.change_status') }}</summary>
                            <form method="POST" action="{{ route('cods.status.transition', $cod) }}" class="mt-3">
                                @csrf
                                <x-form.select name="status_id" :label="__('cod.fields.status')" required
                                    :placeholder="__('cod.form.select_placeholder')"
                                    :options="collect($transitions)->mapWithKeys(fn ($status) => [$status->getKey() => $status->displayName()])->all()" />
                                <x-form.textarea name="reason" :label="__('cod.workflow.reason')" :maxlength="500" :rows="2" :counter="false" />
                                <button type="submit" class="btn btn-hse">{{ __('cod.workflow.apply') }}</button>
                            </form>
                        </details>
                    @endif

                    @if ($canAssign)
                        <details class="hse-workflow">
                            <summary>{{ __('cod.workflow.assign') }}</summary>
                            <form method="POST" action="{{ route('cods.assign-department', $cod) }}" class="mt-3">
                                @csrf
                                <x-form.select name="department_id" :label="__('cod.fields.responsible_department')" required
                                    :placeholder="__('cod.form.select_placeholder')"
                                    :selected="$cod->responsible_department_id"
                                    :options="$departments->mapWithKeys(fn ($department) => [$department->getKey() => $department->displayName()])->all()" />
                                <x-form.textarea name="preventive_curative_actions" :label="__('cod.fields.preventive_curative_actions')" :value="$cod->preventive_curative_actions" :maxlength="$maxLength" :rows="3" />
                                <x-form.checkbox name="potential_risk_gte3" :label="__('cod.fields.potential_risk_gte3')" :checked="(bool) $cod->potential_risk_gte3" />
                                <x-form.input name="reveil_report_number" :label="__('cod.fields.reveil_report_number')" :value="$cod->reveil_report_number" :maxlength="100" />
                                <x-form.checkbox name="other_case" :label="__('cod.fields.other_case')" :checked="(bool) $cod->other_case" />
                                <x-form.textarea name="other_case_details" :label="__('cod.fields.other_case_details')" :value="$cod->other_case_details" :maxlength="$maxLength" :rows="2" />
                                <button type="submit" class="btn btn-hse">{{ __('cod.workflow.assign_button') }}</button>
                            </form>
                        </details>
                    @endif

                    @if ($canClose)
                        <details class="hse-workflow">
                            <summary>{{ __('cod.workflow.close') }}</summary>
                            <form method="POST" action="{{ route('cods.close', $cod) }}" class="mt-3">
                                @csrf
                                <x-form.input name="closure_name" :label="__('cod.fields.closure_name')" :value="$cod->closure_name ?? auth()->user()?->display_name" :maxlength="150" required />
                                <x-form.textarea name="preventive_curative_actions" :label="__('cod.fields.preventive_curative_actions')" :value="$cod->preventive_curative_actions" :maxlength="$maxLength" :rows="3" required />
                                <x-form.checkbox name="potential_risk_gte3" :label="__('cod.fields.potential_risk_gte3')" :checked="(bool) $cod->potential_risk_gte3" />
                                <x-form.input name="reveil_report_number" :label="__('cod.fields.reveil_report_number')" :value="$cod->reveil_report_number" :maxlength="100" />
                                <x-form.checkbox name="other_case" :label="__('cod.fields.other_case')" :checked="(bool) $cod->other_case" />
                                <x-form.textarea name="other_case_details" :label="__('cod.fields.other_case_details')" :value="$cod->other_case_details" :maxlength="$maxLength" :rows="2" />
                                <x-form.textarea name="reason" :label="__('cod.workflow.reason')" :maxlength="500" :rows="2" :counter="false" />
                                <button type="submit" class="btn btn-hse">{{ __('cod.workflow.close_button') }}</button>
                            </form>
                        </details>
                    @endif

                    @if (! $canTransition && ! $canAssign && ! $canClose)
                        <p class="text-body-secondary mb-0">{{ __('cod.workflow.no_action') }}</p>
                    @endif
                </section>

                <section class="hse-card mb-3" aria-labelledby="department-link-title">
                    <h2 class="hse-card__title" id="department-link-title">{{ __('cod.department_link.title') }}</h2>

                    @if ($departmentLinkUrl !== null)
                        <p class="form-text">{{ __('cod.department_link.copy_help') }}</p>
                        <div class="input-group mb-3">
                            <input type="text" class="form-control" readonly value="{{ $departmentLinkUrl }}"
                                aria-label="{{ __('cod.department_link.url_label') }}" data-copy-source>
                            <button type="button" class="btn btn-hse-outline" data-copy-target>
                                <i class="bi bi-clipboard" aria-hidden="true"></i> {{ __('ui.common.copy') }}
                            </button>
                        </div>
                    @endif

                    @if ($departmentLink !== null)
                        @if ($departmentLinkUrl === null)
                            <p class="form-text">{{ __('cod.department_link.regenerate_hint') }}</p>
                        @endif
                        <dl class="hse-detail__grid mb-3">
                            <div class="hse-detail__row">
                                <dt>{{ __('cod.department_link.expires_at') }}</dt>
                                <dd>{{ $formatDateTime($departmentLink->expires_at) }}</dd>
                            </div>
                            <div class="hse-detail__row">
                                <dt>{{ __('cod.department_link.submitted_at') }}</dt>
                                <dd>{{ $formatDateTime($departmentLink->submitted_at) ?? __('cod.show.not_set') }}</dd>
                            </div>
                        </dl>
                        <form method="POST" action="{{ route('cods.department-link.revoke', $cod) }}"
                            onsubmit="return confirm('{{ __('cod.department_link.revoke_confirm') }}');">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                <i class="bi bi-link-45deg" aria-hidden="true"></i> {{ __('cod.department_link.revoke') }}
                            </button>
                        </form>
                        @if (!empty($cod->responsibleDepartment?->notificationEmailAddresses()))
                            <form method="POST" action="{{ route('cods.department-link.send', $cod) }}" class="mt-2">
                                @csrf
                                <button type="submit" class="btn btn-hse btn-sm">
                                    <i class="bi bi-envelope" aria-hidden="true"></i> {{ __('cod.department_link.send_to_department') }}
                                </button>
                            </form>
                        @endif
                    @elseif ($cod->responsible_department_id === null)
                        <p class="text-body-secondary mb-0">{{ __('cod.department_link.assign_first') }}</p>
                    @else
                        <form method="POST" action="{{ route('cods.department-link.store', $cod) }}">
                            @csrf
                            <button type="submit" class="btn btn-hse">
                                <i class="bi bi-link-45deg" aria-hidden="true"></i> {{ __('cod.department_link.generate') }}
                            </button>
                        </form>
                    @endif
                </section>
            @endif

            <section class="hse-card mb-3" aria-labelledby="closure-title">
                <h2 class="hse-card__title" id="closure-title">{{ __('cod.show.section_closure') }}</h2>
                <dl class="hse-detail__grid">
                    <div class="hse-detail__row">
                        <dt>{{ __('cod.fields.closure_name') }}</dt>
                        <dd>{{ $cod->closure_name ?? __('cod.show.not_set') }}</dd>
                    </div>
                    <div class="hse-detail__row">
                        <dt>{{ __('cod.fields.closed_at') }}</dt>
                        <dd>{{ $formatDateTime($cod->closed_at) ?? __('cod.show.not_set') }}</dd>
                    </div>
                    <div class="hse-detail__row hse-detail__row--wide">
                        <dt>{{ __('cod.fields.signature') }}</dt>
                        <dd>
                            @if ($cod->signature)
                                <span class="hse-signature">
                                    <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
                                    {{ __('cod.show.signed_by', [
                                        'name' => $cod->signature->signer_name,
                                        'date' => $formatDateTime($cod->signature->signed_at),
                                    ]) }}
                                </span>
                            @else
                                <span class="text-body-secondary">{{ __('cod.show.not_signed') }}</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="hse-card" aria-labelledby="history-title">
                <h2 class="hse-card__title" id="history-title">{{ __('cod.show.history_title') }}</h2>
                <ol class="hse-timeline list-unstyled mb-0">
                    @forelse ($cod->statusHistory as $entry)
                        <li class="hse-timeline__item">
                            <span class="hse-timeline__dot" aria-hidden="true" style="--hse-dot: {{ $entry->toStatus?->color ?? '#6c757d' }};"></span>
                            <p class="hse-timeline__status">
                                {{ $entry->fromStatus?->displayName() ?? __('cod.show.history_created') }}
                                <i class="bi bi-arrow-right" aria-hidden="true"></i>
                                {{ $entry->toStatus?->displayName() }}
                            </p>
                            <p class="hse-timeline__meta">
                                <time datetime="{{ $entry->created_at?->toIso8601String() }}">{{ $formatDateTime($entry->created_at) }}</time>
                                <span aria-hidden="true">·</span>
                                {{ $entry->actor?->display_name ?? __('cod.show.history_system') }}
                            </p>
                            @if ($entry->reason)
                                <p class="hse-timeline__reason mb-0">{{ __('cod.show.history_reason') }} {{ $entry->reason }}</p>
                            @endif
                        </li>
                    @empty
                        <li class="text-body-secondary">{{ __('cod.show.not_set') }}</li>
                    @endforelse
                </ol>
            </section>
        </div>
    </div>
@endsection

@push('modals')
    <div class="modal fade" id="photoModal" tabindex="-1" aria-labelledby="photoModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="photoModalTitle">{{ __('cod.show.photos_title') }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('ui.common.close') }}"></button>
                </div>
                <div class="modal-body text-center">
                    <img src="" alt="" class="img-fluid" data-photo-target>
                </div>
            </div>
        </div>
    </div>
@endpush

@push('scripts')
    <script>
        (function () {
            var modalElement = document.getElementById('photoModal');
            if (!modalElement || !window.bootstrap) { return; }

            var modal = new window.bootstrap.Modal(modalElement);
            var image = modalElement.querySelector('[data-photo-target]');

            document.querySelectorAll('[data-photo-open]').forEach(function (button) {
                button.addEventListener('click', function () {
                    image.src = button.dataset.photoSrc;
                    image.alt = button.dataset.photoAlt || '';
                    modal.show();
                });
            });

            modalElement.addEventListener('hidden.bs.modal', function () {
                image.src = '';
            });
        })();
    </script>
@endpush

@push('scripts')
    <script>
        (function () {
            var source = document.querySelector('[data-copy-source]');
            var button = document.querySelector('[data-copy-target]');
            if (!source || !button || !navigator.clipboard) { return; }

            button.addEventListener('click', function () {
                navigator.clipboard.writeText(source.value).then(function () {
                    var original = button.innerHTML;
                    button.innerHTML = '{{ __('ui.common.copied') }}';
                    window.setTimeout(function () { button.innerHTML = original; }, 2000);
                });
            });
        })();
    </script>
@endpush
