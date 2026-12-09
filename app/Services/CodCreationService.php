<?php

namespace App\Services;

use App\Models\Cod;
use App\Models\CodAttachment;
use App\Models\CodStatus;
use App\Models\CodStatusHistory;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Creates a COD with its number, initial status history and private photos
 * in one transaction (spec §8.2). An anonymous COD stores no identity at all.
 */
final class CodCreationService
{
    public const DISK = 'private';

    public function __construct(
        private readonly CodNumberGenerator $numbers,
        private readonly AuditLogger $audit,
        private readonly CodImageProcessor $images,
        private readonly CodNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated input
     * @param  array<int, UploadedFile>  $photos
     */
    public function create(array $data, ?User $initiator, bool $anonymous, array $photos = [], ?Request $request = null): Cod
    {
        $stored = [];

        try {
            return DB::transaction(function () use ($data, $initiator, $anonymous, $photos, $request, &$stored): Cod {
                // A deadlock retry starts over: drop files from the failed attempt.
                $this->deleteFiles($stored);
                $stored = [];

                $status = CodStatus::query()->where('code', CodStatus::CODE_LANCE)->firstOrFail();
                $otherSite = Site::query()->whereKey($data['site_id'])->where('code', Site::CODE_OTHER)->exists();

                $cod = $this->numbers->createCod([
                    'cod_type_id' => $data['cod_type_id'],
                    'status_id' => $status->getKey(),
                    'site_id' => $data['site_id'],
                    'location_id' => $otherSite ? null : $data['location_id'],
                    'location_free_text' => $otherSite ? $data['location_free_text'] : null,
                    'observed_date' => $data['observed_date'],
                    'observed_time' => $data['observed_time'],
                    'observation' => $data['observation'],
                    'immediate_corrective_actions' => $data['immediate_corrective_actions'] ?? null,
                    'hse_informed' => (bool) $data['hse_informed'],
                    'improvement_proposal' => $data['improvement_proposal'] ?? null,
                    'observer_name' => $anonymous ? null : ($data['observer_name'] ?? null),
                    'observer_department_id' => $anonymous ? null : ($data['observer_department_id'] ?? null),
                    'observer_service' => $anonymous ? null : ($data['observer_service'] ?? null),
                    'initiator_id' => $anonymous ? null : $initiator?->getKey(),
                    'is_anonymous' => $anonymous,
                ]);

                CodStatusHistory::create([
                    'cod_id' => $cod->getKey(),
                    'from_status_id' => null,
                    'to_status_id' => $status->getKey(),
                    'actor_user_id' => $anonymous ? null : $initiator?->getKey(),
                ]);

                foreach (array_values($photos) as $index => $photo) {
                    $stored[] = $this->storePhoto($cod, $photo, $index, $anonymous ? null : $initiator);
                }

                // No actor and no IP for an anonymous COD: nothing identifying is kept.
                $this->audit->log(
                    'cod.created',
                    $cod,
                    $anonymous ? null : $initiator,
                    null,
                    ['number' => $cod->number, 'is_anonymous' => $anonymous, 'photos' => count($photos)],
                    $anonymous ? null : $request,
                );

                $this->notifier->created($cod);

                return $cod;
            }, 3);
        } catch (Throwable $exception) {
            $this->deleteFiles($stored);

            throw $exception;
        }
    }

    private function storePhoto(Cod $cod, UploadedFile $photo, int $index, ?User $uploader): string
    {
        // Only the processed image is stored: decoded, EXIF-rotated/stripped,
        // capped in resolution and compressed towards the configured target.
        $processed = $this->images->process($photo);

        $name = Str::random(40).'.'.$processed['extension'];
        $path = 'cods/'.$cod->getKey().'/'.$name;

        if (! Storage::disk(self::DISK)->put($path, $processed['contents'])) {
            throw new RuntimeException('Unable to store the photo.');
        }

        CodAttachment::create([
            'cod_id' => $cod->getKey(),
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => Str::limit(basename((string) $photo->getClientOriginalName()), 250, ''),
            'stored_name' => $name,
            'mime_type' => $processed['mime'],
            'size_bytes' => strlen($processed['contents']),
            'uploaded_by_user_id' => $uploader?->getKey(),
            'sort_order' => $index,
        ]);

        return $path;
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function deleteFiles(array $paths): void
    {
        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }
}
