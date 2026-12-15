<?php

namespace App\Services;

use App\Models\Cod;
use App\Models\CodInternalAttachment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mime\MimeTypes;
use Throwable;

/**
 * Storage, transaction and audit for internal COD attachments.
 * Files are streamed to the private disk (never loaded into memory) and
 * stored under cods/{cod_id}/internal/ with a random single-extension name.
 */
final class CodInternalAttachmentService
{
    public const DISK = 'private';

    public function __construct(
        private readonly AuditLogger $audit,
    ) {}

    public function add(Cod $cod, UploadedFile $file, User $actor, ?Request $request = null): CodInternalAttachment
    {
        $extension = self::canonicalExtension($file);
        $storedName = Str::random(40).'.'.$extension;
        $directory = 'cods/'.$cod->getKey().'/internal';
        $path = $directory.'/'.$storedName;
        $originalName = Str::limit(basename((string) $file->getClientOriginalName()), 250, '');

        try {
            return DB::transaction(function () use ($cod, $file, $actor, $request, $extension, $storedName, $directory, $path, $originalName): CodInternalAttachment {
                // A deadlock retry starts over: drop the file from a failed attempt.
                Storage::disk(self::DISK)->delete($path);

                if (! Storage::disk(self::DISK)->putFileAs($directory, $file, $storedName)) {
                    throw new RuntimeException('Unable to store the internal file.');
                }

                $attachment = CodInternalAttachment::create([
                    'cod_id' => $cod->getKey(),
                    'disk' => self::DISK,
                    'path' => $path,
                    'original_name' => $originalName,
                    'stored_name' => $storedName,
                    'extension' => $extension,
                    'mime_type' => self::canonicalMime($file, $extension),
                    'size_bytes' => (int) $file->getSize(),
                    'uploaded_by_user_id' => $actor->getKey(),
                ]);

                $this->audit->log(
                    'cod.internal_attachment.added',
                    $cod,
                    $actor,
                    null,
                    $this->snapshot($cod, $attachment),
                    $request,
                );

                return $attachment;
            }, 3);
        } catch (Throwable $exception) {
            try {
                Storage::disk(self::DISK)->delete($path);
            } catch (Throwable) {
                // The original failure is the one to surface.
            }

            throw $exception;
        }
    }

    public function remove(Cod $cod, CodInternalAttachment $attachment, User $actor, ?Request $request = null): void
    {
        $snapshot = $this->snapshot($cod, $attachment);
        $path = $attachment->path;
        $disk = $attachment->disk ?: self::DISK;

        DB::transaction(function () use ($cod, $attachment, $actor, $request, $snapshot): void {
            $attachment->delete();

            $this->audit->log(
                'cod.internal_attachment.deleted',
                $cod,
                $actor,
                $snapshot,
                null,
                $request,
            );
        }, 3);

        try {
            $storage = Storage::disk($disk);
            if ($storage->exists($path)) {
                $storage->delete($path);
            }
        } catch (Throwable) {
            // The row and audit row already stand; a leftover file is
            // surfaced by monitoring (CodController::destroy pattern).
        }
    }

    private static function canonicalExtension(UploadedFile $file): string
    {
        $extension = strtolower(pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION));

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    private static function canonicalMime(UploadedFile $file, string $extension): string
    {
        $detected = self::detectedMime($file);

        $expected = match ($extension) {
            'pdf' => 'application/pdf',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        // OOXML zips sniffed as application/zip by libmagic: store the
        // canonical document MIME, download is forced-attachment anyway.
        return $detected === 'application/zip' ? $expected : $detected;
    }

    /**
     * Server-detected MIME from the file bytes (finfo), mirroring the
     * FormRequest check so the stored mime_type is the detected one.
     */
    private static function detectedMime(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        $guessed = $path !== false ? (new MimeTypes)->guessMimeType($path) : null;

        return $guessed ?? (string) $file->getMimeType();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Cod $cod, CodInternalAttachment $attachment): array
    {
        return [
            'number' => $cod->number,
            'internal_attachment_id' => $attachment->getKey(),
            'cod_id' => $cod->getKey(),
            'original_name' => $attachment->original_name,
            'extension' => $attachment->extension,
            'mime_type' => $attachment->mime_type,
            'size_bytes' => (int) $attachment->size_bytes,
        ];
    }
}
