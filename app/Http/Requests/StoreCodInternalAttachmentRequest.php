<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Mime\MimeTypes;

/**
 * Internal file upload on a COD (admin / HSE inspector only, any status).
 * No size rule by owner decision; only the extension allowlist, a
 * double-extension guard and extension/server-MIME agreement are enforced.
 */
class StoreCodInternalAttachmentRequest extends FormRequest
{
    /**
     * Allowed client extension => server-detected MIME(s) that must agree.
     *
     * @var array<string, array<int, string>>
     */
    public const EXTENSION_MIMES = [
        'pdf' => ['application/pdf'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    /**
     * Dot-segments before the final extension that mark a double-extension
     * attempt (e.g. `evil.php.pdf`) even when the final extension is allowed.
     *
     * @var array<int, string>
     */
    private const BLOCKED_SEGMENTS = [
        'php', 'phtml', 'phar', 'exe', 'com', 'scr', 'bat', 'cmd', 'sh', 'bash',
        'js', 'mjs', 'html', 'htm', 'xhtml', 'shtml', 'svg', 'xml', 'xsl',
        'zip', 'jar', 'asp', 'aspx', 'jsp', 'py', 'rb', 'pl', 'cgi', 'swf',
    ];

    public function authorize(): bool
    {
        // SEC-24: the route {cod} is a plain integer, resolved only after
        // this check in the controller. CodPolicy::addInternalAttachment()
        // returns exactly canViewAllCods(), and the controller re-checks
        // the policy with the resolved Cod before storing anything, so a
        // plain user gets a uniform 403 for existing and missing CODs.
        return (bool) $this->user()?->canViewAllCods();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', $this->extensionAndMimeAgree()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('cod.messages.internal_attachment_invalid'),
            'file.file' => __('cod.messages.internal_attachment_invalid'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => __('cod.fields.internal_attachment')];
    }

    private function extensionAndMimeAgree(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                $fail(__('cod.messages.internal_attachment_invalid'));

                return;
            }

            $name = basename((string) $value->getClientOriginalName());
            $segments = explode('.', strtolower($name));
            $extension = (string) array_pop($segments);

            if (! isset(self::EXTENSION_MIMES[$extension])) {
                $fail(__('cod.messages.internal_attachment_invalid'));

                return;
            }

            foreach ($segments as $segment) {
                if (in_array($segment, self::BLOCKED_SEGMENTS, true)) {
                    $fail(__('cod.messages.internal_attachment_invalid'));

                    return;
                }
            }

            $detected = self::detectedMime($value);

            if (in_array($detected, self::EXTENSION_MIMES[$extension], true)) {
                return;
            }

            // OOXML containers are plain zips: libmagic may report
            // application/zip. Accept only when the package declares the
            // matching main part in its [Content_Types].xml.
            if (($extension === 'docx' || $extension === 'xlsx')
                && $detected === 'application/zip'
                && self::officePackageDeclares($value, $extension)) {
                return;
            }

            $fail(__('cod.messages.internal_attachment_invalid'));
        };
    }

    /**
     * Server-detected MIME from the file bytes (finfo), never from the
     * client-supplied name or MIME. Used instead of getMimeType() so the
     * check is content-based for real uploads and test fakes alike.
     */
    private static function detectedMime(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $guessed = $path !== false ? (new MimeTypes)->guessMimeType($path) : null;

        return $guessed ?? (string) $file->getMimeType();
    }

    /**
     * SEC-25/SEC-26: an OOXML package is accepted only when its
     * [Content_Types].xml structurally declares the matching main part
     * (an Override for /word/document.xml resp. /xl/workbook.xml with the
     * exact main-part ContentType) — a mere substring anywhere in the
     * entry (e.g. inside an XML comment) is not enough. The entry size is
     * checked via ZipArchive::statName() BEFORE anything is inflated, so
     * an oversized [Content_Types].xml is rejected before any unbounded
     * decompression into memory.
     */
    private const MAX_CONTENT_TYPES_BYTES = 1048576;

    private static function officePackageDeclares(UploadedFile $file, string $extension): bool
    {
        $path = $file->getRealPath();

        if ($path === false || ! class_exists(\ZipArchive::class)) {
            return false;
        }

        $zip = new \ZipArchive;

        if ($zip->open($path) !== true) {
            return false;
        }

        try {
            $stat = $zip->statName('[Content_Types].xml');

            if ($stat === false || (int) ($stat['size'] ?? 0) > self::MAX_CONTENT_TYPES_BYTES) {
                return false;
            }

            $contentTypes = $zip->getFromName('[Content_Types].xml');

            if (! is_string($contentTypes) || $contentTypes === '') {
                return false;
            }
        } finally {
            $zip->close();
        }

        [$partName, $contentType] = $extension === 'docx'
            ? ['/word/document.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml']
            : ['/xl/workbook.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'];

        $xml = simplexml_load_string($contentTypes, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($xml === false) {
            return false;
        }

        $overrides = $xml->xpath("//*[local-name()='Override']") ?: [];

        foreach ($overrides as $override) {
            $attributes = $override->attributes();

            if ((string) ($attributes['PartName'] ?? '') === $partName
                && (string) ($attributes['ContentType'] ?? '') === $contentType) {
                return true;
            }
        }

        return false;
    }
}
