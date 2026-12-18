<?php

namespace App\Http\Controllers;

use App\Models\Cod;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CodAttachmentController extends Controller
{
    /**
     * Serve a private photo after the COD view policy passed (spec §8.4).
     * Files live outside the public directory and have no direct URL.
     *
     * SEC-33: ids are plain integers, never implicit model binding. The COD
     * is resolved first only because the view policy is COD-dependent
     * (creator or privileged); Gate::authorize then runs BEFORE any
     * attachment resolution, so an unauthorized user gets a uniform 403 for
     * existing, missing and cross-COD attachment ids, while an authorized
     * caller gets a scoped 404. (COD existence itself stays a 404 for a
     * missing COD — low-sensitivity, sequential ids.)
     */
    public function show(int $cod, int $attachment): StreamedResponse
    {
        $codModel = Cod::query()->findOrFail($cod);

        Gate::authorize('view', $codModel);

        $attachmentModel = $codModel->attachments()->findOrFail($attachment);

        $disk = Storage::disk($attachmentModel->disk);

        abort_unless($disk->exists($attachmentModel->path), 404);

        return $disk->response($attachmentModel->path, $attachmentModel->stored_name, [
            'Content-Type' => $attachmentModel->mime_type,
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
