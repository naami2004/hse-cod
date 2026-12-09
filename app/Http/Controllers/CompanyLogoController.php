<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyLogoController extends Controller
{
    /**
     * Serve the logo uploaded in Administration > Paramètres.
     *
     * The file lives on the `public` disk. Serving it through a route keeps the
     * logo working even when the `public/storage` symlink is missing, which is
     * the case on the Linux server.
     */
    public function show(): StreamedResponse
    {
        $path = (string) AppSetting::getValue(AppSetting::KEY_COMPANY_LOGO_PATH, '');
        $disk = Storage::disk('public');

        abort_if($path === '' || ! $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => (string) $disk->mimeType($path),
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
