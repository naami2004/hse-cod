<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCodInternalAttachmentRequest;
use App\Models\Cod;
use App\Models\CodInternalAttachment;
use App\Services\CodInternalAttachmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CodInternalAttachmentController extends Controller
{
    /**
     * Add an internal file to a COD.
     *
     * SEC-24: route ids are plain integers, never implicit model binding.
     * The FormRequest authorizes by role first (403 for every unauthorized
     * caller, existing or missing ids alike); only then is the COD resolved
     * here, so an authorized caller probing a missing COD gets a plain 404
     * and no existence signal leaks to unauthorized roles.
     */
    public function store(StoreCodInternalAttachmentRequest $request, int $cod, CodInternalAttachmentService $service): RedirectResponse
    {
        $codModel = Cod::query()->findOrFail($cod);

        Gate::authorize('addInternalAttachment', $codModel);

        $attachment = $service->add($codModel, $request->file('file'), $request->user(), $request);

        return back()->with('success', __('cod.messages.internal_attachment_added', [
            'name' => $attachment->original_name,
            'number' => $codModel->number,
        ]));
    }

    /**
     * Stream an internal file as a forced download.
     *
     * SEC-24: authorization is checked BEFORE any id resolution, so an
     * unauthorized role always gets 403 (existing and missing ids alike);
     * an authorized caller gets a scoped 404 for a missing id or a file
     * belonging to another COD. No implicit-binding existence oracle.
     */
    public function download(Request $request, int $cod, int $internalAttachment): StreamedResponse
    {
        Gate::authorize('viewInternalAttachments', $this->resolveAuthorizedCod($request, $cod));

        $attachment = $this->resolveScopedAttachment($cod, $internalAttachment);

        $disk = Storage::disk($attachment->disk);

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, self::downloadName($attachment->original_name), [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(
        Request $request,
        int $cod,
        int $internalAttachment,
        CodInternalAttachmentService $service,
    ): RedirectResponse {
        $codModel = $this->resolveAuthorizedCod($request, $cod);

        Gate::authorize('deleteInternalAttachment', $codModel);

        $attachment = $this->resolveScopedAttachment($cod, $internalAttachment);

        $service->remove($codModel, $attachment, $request->user(), $request);

        return back()->with('success', __('cod.messages.internal_attachment_deleted', [
            'name' => $attachment->original_name,
            'number' => $codModel->number,
        ]));
    }

    /**
     * Role gate first (the CodPolicy internal-attachment methods return
     * exactly canViewAllCods()), then COD resolution. Splitting the check
     * this way keeps unauthorized callers at a uniform 403 for both
     * existing and missing COD/attachment ids (SEC-24).
     */
    private function resolveAuthorizedCod(Request $request, int $cod): Cod
    {
        abort_unless($request->user()?->canViewAllCods() ?? false, 403);

        return Cod::query()->findOrFail($cod);
    }

    /**
     * Scoped lookup: a missing id and another COD's file are the same 404.
     */
    private function resolveScopedAttachment(int $cod, int $internalAttachment): CodInternalAttachment
    {
        return CodInternalAttachment::query()
            ->whereKey($internalAttachment)
            ->where('cod_id', $cod)
            ->firstOrFail();
    }

    /**
     * Strip characters that must never reach a response header.
     */
    private static function downloadName(string $name): string
    {
        $clean = preg_replace('/["\\\\\r\n\x00-\x1F\x7F]/', '_', $name) ?? 'file';

        return trim($clean) !== '' ? trim($clean) : 'file';
    }
}
