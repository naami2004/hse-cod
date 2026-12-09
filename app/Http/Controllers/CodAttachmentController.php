<?php

namespace App\Http\Controllers;

use App\Models\Cod;
use App\Models\CodAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CodAttachmentController extends Controller
{
    /**
     * Serve a private photo after the COD view policy passed (spec §8.4).
     * Files live outside the public directory and have no direct URL.
     */
    public function show(Cod $cod, CodAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $cod);

        abort_unless($attachment->cod_id === $cod->getKey(), 404);

        $disk = Storage::disk($attachment->disk);

        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->stored_name, [
            'Content-Type' => $attachment->mime_type,
            'Cache-Control' => 'private, max-age=300',
        ]);
    }
}
