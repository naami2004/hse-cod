<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCodRequest;
use App\Http\Requests\UpdateCodRequest;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\CodType;
use App\Models\Department;
use App\Models\Laureate;
use App\Models\Location;
use App\Models\Site;
use App\Services\AnonymousCaptcha;
use App\Services\AuditLogger;
use App\Services\CodCreationService;
use App\Services\CodNumberGenerator;
use App\Services\CodSearchService;
use App\Services\CodWorkflow;
use App\Services\DepartmentLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class CodController extends Controller
{
    /**
     * Search page shell; rows are loaded by `cods.search` (AJAX).
     */
    public function index(Request $request, CodSearchService $search): View
    {
        return view('cods.index', [
            'filters' => $search->normalizeFilters($request->query()),
            'statuses' => CodStatus::query()->orderBy('sort_order')->get(),
            'sites' => $this->activeSites(),
            'locations' => Location::query()->with('site')->where('is_active', true)->orderBy('sort_order')->get(),
            'departments' => $this->activeDepartments(),
            'canExport' => (bool) $request->user()?->canViewAllCods(),
        ]);
    }

    /**
     * Creation form, for a signed-in user or an anonymous visitor (spec §8.2, §8.7).
     */
    public function create(Request $request, AnonymousCaptcha $captcha): View
    {
        $user = $request->user();
        $isAnonymous = $user === null || $request->boolean('anonymous');

        return $this->codForm($request, $captcha, $isAnonymous, null);
    }

    /**
     * Owner edit, while the COD is still at `lance` (spec §8.2).
     */
    public function edit(Request $request, Cod $cod, AnonymousCaptcha $captcha): View
    {
        Gate::authorize('update', $cod);

        return $this->codForm($request, $captcha, false, $cod);
    }

    private function codForm(Request $request, AnonymousCaptcha $captcha, bool $isAnonymous, ?Cod $cod): View
    {
        $user = $request->user();
        $now = now((string) config('cod.display_timezone'));

        $sites = $this->activeSites();

        $locationsBySite = Location::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->groupBy('site_id')
            ->map(fn ($locations) => $locations
                ->map(fn (Location $location): array => ['id' => $location->getKey(), 'label' => $location->displayName()])
                ->values()
                ->all())
            ->all();

        $defaults = $cod !== null
            ? [
                'observed_date' => $cod->observed_date?->toDateString(),
                'observed_time' => substr((string) $cod->observed_time, 0, 5),
                'observer_name' => $cod->observer_name,
                'observer_department_id' => $cod->observer_department_id,
                'observer_service' => $cod->observer_service,
            ]
            : [
                'observed_date' => $now->toDateString(),
                'observed_time' => $now->format('H:i'),
                'observer_name' => $isAnonymous ? null : $user?->display_name,
                'observer_department_id' => $isAnonymous ? null : $user?->department_id,
                'observer_service' => $isAnonymous ? null : $user?->service,
            ];

        return view('cods.create', [
            'cod' => $cod,
            'types' => CodType::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'sites' => $sites,
            'locationsBySite' => $locationsBySite,
            'otherSiteId' => $sites->firstWhere('code', Site::CODE_OTHER)?->getKey(),
            'departments' => $this->activeDepartments(),
            'defaults' => $defaults,
            'isAnonymous' => $isAnonymous,
            'captchaQuestion' => $isAnonymous ? $captcha->issue($request->session()) : null,
            'maxPhotos' => StoreCodRequest::MAX_PHOTOS,
            'maxLength' => (int) config('cod.text_max_length', 300),
        ]);
    }

    public function store(StoreCodRequest $request, CodCreationService $creator): RedirectResponse
    {
        $anonymous = $request->isAnonymous();

        $cod = $creator->create(
            $request->validated(),
            $request->user(),
            $anonymous,
            $request->file('photos', []),
            $request,
        );

        // An anonymous author can never open the COD afterwards: show the number once.
        if ($anonymous) {
            return redirect()->route('cods.submitted')->with('submitted_number', $cod->number);
        }

        return redirect()
            ->route('cods.show', $cod)
            ->with('success', __('cod.messages.created', ['number' => $cod->number]));
    }

    /**
     * Owner edit of the author's own COD while it is still at `lance` (spec §8.2).
     * The number, status, history, signature and photos are never touched here.
     */
    public function update(UpdateCodRequest $request, Cod $cod, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('update', $cod);

        $data = $request->validated();
        $fields = [
            'cod_type_id', 'site_id', 'location_id', 'location_free_text',
            'observed_date', 'observed_time', 'observation',
            'immediate_corrective_actions', 'hse_informed', 'improvement_proposal',
            'observer_name', 'observer_department_id', 'observer_service',
        ];

        $otherSite = Site::query()
            ->whereKey($data['site_id'])
            ->where('code', Site::CODE_OTHER)
            ->exists();

        $before = $cod->only($fields);

        $cod->forceFill([
            'cod_type_id' => $data['cod_type_id'],
            'site_id' => $data['site_id'],
            'location_id' => $otherSite ? null : ($data['location_id'] ?? null),
            'location_free_text' => $otherSite ? $data['location_free_text'] : null,
            'observed_date' => $data['observed_date'],
            'observed_time' => $data['observed_time'],
            'observation' => $data['observation'],
            'immediate_corrective_actions' => $data['immediate_corrective_actions'] ?? null,
            'hse_informed' => (bool) $data['hse_informed'],
            'improvement_proposal' => $data['improvement_proposal'] ?? null,
            'observer_name' => $data['observer_name'],
            'observer_department_id' => $data['observer_department_id'],
            'observer_service' => $data['observer_service'] ?? null,
        ])->save();

        $audit->log('cod.updated', $cod, $request->user(), $before, $cod->refresh()->only($fields), $request);

        return redirect()
            ->route('cods.show', $cod)
            ->with('success', __('cod.messages.updated', ['number' => $cod->number]));
    }

    /**
     * Creator-only deletion while the COD is still at `lance` (CodPolicy::delete).
     * The audit row is written first (audit_logs has no FK to cods, so it
     * survives the deletion); children cascade except laureates, whose FK
     * restricts deletion, so they are removed in the same transaction
     * (PurgeCods pattern). Photo files are removed after the commit.
     */
    public function destroy(Request $request, Cod $cod, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('delete', $cod);

        $number = $cod->number;
        $numberYear = (int) $cod->number_year;
        $numberSeq = (int) $cod->number_seq;
        $paths = $cod->attachments()->pluck('path')->all();
        // Internal files cascade as rows; collect bytes before the
        // transaction and remove them after the commit (below).
        $paths = array_merge($paths, $cod->internalAttachments()->pluck('path')->all());

        DB::transaction(function () use ($request, $cod, $audit, $number, $numberYear, $numberSeq): void {
            $audit->log(
                'cod.deleted',
                $cod,
                $request->user(),
                ['number' => $number, 'status' => $cod->status?->code],
                null,
                $request,
            );

            // laureates.cod_id is restrictOnDelete; every other child
            // (attachments, comments, status history, signature, department
            // links) cascades from the cods foreign keys.
            Laureate::query()->where('cod_id', $cod->getKey())->delete();

            $cod->delete();

            // A deleted COD's sequence must never be reused: raise the
            // year's floor past it (QA 2026-12-15 hardening, spec §D.3a).
            CodNumberGenerator::raiseFloor($numberYear, $numberSeq);
        });

        $disk = Storage::disk(CodCreationService::DISK);
        foreach ($paths as $path) {
            try {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                }
            } catch (Throwable) {
                // The COD is already gone; a leftover file is surfaced by
                // monitoring, not by failing the deletion (PurgeCods pattern).
            }
        }
        $disk->deleteDirectory('cods/'.$cod->getKey());

        return redirect()
            ->route('home')
            ->with('success', __('cod.messages.deleted', ['number' => $number]));
    }

    /**
     * Confirmation shown once after an anonymous submission.
     */
    public function submitted(Request $request): View|RedirectResponse
    {
        $number = $request->session()->get('submitted_number');

        if (! is_string($number)) {
            return redirect()->route($request->user() ? 'home' : 'login');
        }

        return view('cods.submitted', ['number' => $number]);
    }

    public function show(Request $request, Cod $cod, CodWorkflow $workflow, DepartmentLinkService $links): View
    {
        Gate::authorize('view', $cod);

        $user = $request->user();
        $privileged = $user->canViewAllCods();

        $cod->load([
            'type', 'status', 'site', 'location', 'observerDepartment', 'responsibleDepartment',
            'attachments', 'signature', 'closedBy',
            'statusHistory' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'statusHistory.fromStatus', 'statusHistory.toStatus', 'statusHistory.actor',
        ]);

        // Internal HSE comments are never loaded for a plain user (spec §8.4).
        if ($privileged) {
            $cod->load(['comments' => fn ($query) => $query->orderBy('created_at'), 'comments.user']);
            // Internal attachments exist only for admin / hse_inspector:
            // null for everyone else (comments pattern).
            $cod->load('internalAttachments.uploadedBy');
        }

        // Per-attachment "added" date for the detail page, from the audit
        // trail (rows stay in the DB; deleted-file entries are not rendered).
        // Prefer the attachment id in the payload; legacy payloads without
        // internal_attachment_id fall back to original_name. Null when not
        // privileged; per-attachment null when no 'added' entry matches.
        $internalAttachmentAddedAt = null;
        if ($privileged) {
            $addedById = [];
            $legacyByName = [];
            $addedAudits = AuditLog::query()
                ->where('auditable_type', Cod::class)
                ->where('auditable_id', $cod->getKey())
                ->where('action', 'cod.internal_attachment.added')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();
            foreach ($addedAudits as $entry) {
                $values = is_array($entry->new_values) ? $entry->new_values : [];
                $attachmentId = $values['internal_attachment_id'] ?? null;
                if (is_numeric($attachmentId)) {
                    $addedById[(int) $attachmentId] ??= $entry->created_at;
                } elseif (is_string($values['original_name'] ?? null)) {
                    $legacyByName[$values['original_name']][] = $entry->created_at;
                }
            }
            $internalAttachmentAddedAt = [];
            foreach ($cod->internalAttachments as $attachment) {
                $key = $attachment->getKey();
                if (array_key_exists($key, $addedById)) {
                    $internalAttachmentAddedAt[$key] = $addedById[$key];
                } elseif (! empty($legacyByName[$attachment->original_name])) {
                    $internalAttachmentAddedAt[$key] = array_shift($legacyByName[$attachment->original_name]);
                } else {
                    $internalAttachmentAddedAt[$key] = null;
                }
            }
        }

        // Per-attachment uploader display name, privileged viewers only:
        // null per attachment when the uploader account no longer exists.
        $internalAttachmentUploadedBy = null;
        if ($privileged) {
            $internalAttachmentUploadedBy = [];
            foreach ($cod->internalAttachments as $attachment) {
                $internalAttachmentUploadedBy[$attachment->getKey()] = $attachment->uploadedBy?->display_name;
            }
        }

        $departmentLink = $privileged ? $cod->activeDepartmentLink : null;
        $departmentLinkToken = $request->session()->get('department_link_token');

        return view('cods.show', [
            'cod' => $cod,
            'comments' => $privileged ? $cod->comments : null,
            'privileged' => $privileged,
            'canComment' => $user->can('comment', $cod),
            'canTransition' => $user->can('transition', $cod),
            'canAssign' => $user->can('assign', $cod),
            'canClose' => $privileged && $workflow->canClose($cod, $user),
            'canExport' => $user->can('export', $cod),
            'transitions' => $privileged ? $workflow->allowedTransitions($cod, $user) : [],
            'departmentLink' => $departmentLink,
            'departmentLinkUrl' => is_string($departmentLinkToken)
                ? route('department-link.show', $departmentLinkToken)
                : ($departmentLink !== null ? $links->displayUrl($departmentLink) : null),
            'departments' => $privileged ? $this->activeDepartments() : collect(),
            'internalAttachments' => $privileged ? $cod->internalAttachments : null,
            'internalAttachmentAddedAt' => $internalAttachmentAddedAt,
            'internalAttachmentUploadedBy' => $internalAttachmentUploadedBy,
            'canAddInternalAttachment' => $privileged && $user->can('addInternalAttachment', $cod),
            'canDeleteInternalAttachments' => $privileged && $user->can('deleteInternalAttachment', $cod),
            'maxLength' => (int) config('cod.text_max_length', 300),
        ]);
    }

    private function activeSites()
    {
        return Site::query()->where('is_active', true)->orderBy('sort_order')->orderBy('code')->get();
    }

    private function activeDepartments()
    {
        return Department::query()->where('is_active', true)->orderBy('sort_order')->orderBy('code')->get();
    }
}
