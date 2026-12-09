<?php

namespace App\Console\Commands;

use App\Models\Cod;
use App\Models\CodAttachment;
use App\Models\Laureate;
use App\Models\LaureatePeriod;
use App\Services\AuditLogger;
use App\Services\CodCreationService;
use App\Services\CodNumberGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Delete every COD and every laureate record, and keep the reference data.
 *
 * Children (photos, comments, status history, signature, department links) go
 * with the COD through the foreign keys, and the photo files are removed from
 * the private disk. Laureates and laureate periods are deleted explicitly
 * (their foreign keys are restrictOnDelete). The rest of the reference data
 * (statuses, types, sites, departments, users, settings) is never touched.
 *
 * The COD numbering counter is reset after a real purge, so the next COD
 * restarts at sequence 1 for its year.
 */
class PurgeCods extends Command
{
    protected $signature = 'cods:purge
        {--dry-run : Show what would be deleted, without writing anything}
        {--yes : Skip the confirmation prompt}
        {--chunk=200 : Rows deleted per transaction}';

    protected $description = 'Delete all CODs, laureates and laureate periods, keeping reference data and resetting the COD counter';

    public function handle(AuditLogger $audit): int
    {
        $chunk = max(1, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');

        $total = Cod::query()->count();
        $periods = LaureatePeriod::query()->count();
        $counterKeys = $this->counterKeys();

        if ($total === 0 && $periods === 0 && $counterKeys === []) {
            $this->info('No COD and no laureate period to delete.');

            return self::SUCCESS;
        }

        $this->reportPlan($total, $periods, $counterKeys);

        if ($dryRun) {
            $this->line('');
            $this->comment('Dry run: nothing was deleted.');

            return self::SUCCESS;
        }

        $question = $total > 0
            ? "Delete {$total} COD(s), their photos, {$periods} laureate period(s), and reset the COD counter?"
            : "Delete {$periods} laureate period(s) and reset the COD counter?";

        if (! $this->option('yes') && ! $this->confirm($question)) {
            $this->line('Cancelled.');

            return self::SUCCESS;
        }

        [$deleted, $photos, $laureates, $failures] = $this->deleteInChunks($chunk);
        [$laureatesFromPeriods, $deletedPeriods] = $this->deletePeriods();
        $laureates += $laureatesFromPeriods;
        $resetCounters = $this->resetCounters();

        $audit->log('cods.purged', null, null, null, [
            'cods' => $deleted,
            'photos' => $photos,
            'laureates' => $laureates,
            'periods' => $deletedPeriods,
            'counters_reset' => $resetCounters,
            'failed' => $failures,
        ]);

        $this->reportResult($deleted, $photos, $laureates, $deletedPeriods, $resetCounters, $failures, $dryRun);

        return self::SUCCESS;
    }

    private function reportPlan(int $total, int $periods, array $counterKeys): void
    {
        $statuses = DB::table('cods')
            ->join('cod_statuses', 'cod_statuses.id', '=', 'cods.status_id')
            ->groupBy('cod_statuses.code')
            ->orderBy('cod_statuses.code')
            ->get([
                'cod_statuses.code as status',
                DB::raw('COUNT(*) as total'),
            ]);

        if ($statuses->isNotEmpty()) {
            $this->table(
                ['Status', 'CODs'],
                $statuses->map(static fn ($row) => [$row->status, $row->total])->all()
            );
            $this->line('');
        }

        $this->line('CODs: '.number_format($total));
        $this->line('Photos: '.number_format(CodAttachment::query()->count()).' row(s)');
        $this->line('Laureates: '.number_format(Laureate::query()->count()).' row(s)');
        $this->line('Laureate periods: '.number_format($periods).' row(s)');
        $this->line('COD counter floor(s): '.number_format(count($counterKeys)).' (will be reset)');
    }

    private function reportResult(int $deleted, int $photos, int $laureates, int $deletedPeriods, int $resetCounters, int $failures, bool $dryRun): void
    {
        $this->line('');
        $this->info(sprintf(
            '%d COD deleted, %d photo file(s) removed, %d laureate(s) removed, %d laureate period(s) removed, %d COD counter(s) reset.',
            $deleted,
            $photos,
            $laureates,
            $deletedPeriods,
            $resetCounters
        ));
        if ($failures > 0) {
            $this->warn($failures.' photo file(s) could not be removed.');
        }
        $this->comment($dryRun ? 'Dry run: nothing was deleted.' : 'Reference data kept: statuses, types, sites, departments, users, settings. COD numbering restarts at 1.');
    }

    /**
     * @return array{0: int, 1: int, 2: int, 3: int} deleted cods, removed photo files, deleted laureates, failed removals
     */
    private function deleteInChunks(int $chunk): array
    {
        $deleted = 0;
        $photos = 0;
        $laureates = 0;
        $failures = 0;

        // chunkById keeps the cursor past the last deleted id: deleting while
        // paging never skips a row and never reloads the whole table.
        Cod::query()->orderBy('id')->chunkById($chunk, function ($cods) use (&$deleted, &$photos, &$laureates, &$failures): void {
            $ids = $cods->pluck('id')->all();
            $paths = CodAttachment::query()->whereIn('cod_id', $ids)->pluck('path')->all();

            DB::transaction(function () use ($ids, &$laureates): void {
                // laureates.cod_id is restrictOnDelete, so the laureates that
                // reference these CODs must go first, in the same transaction.
                $laureates += Laureate::query()->whereIn('cod_id', $ids)->delete();

                Cod::query()->whereIn('id', $ids)->delete();
            });

            [$removed, $failed] = $this->removePhotos($ids, $paths);

            $deleted += count($ids);
            $photos += $removed;
            $failures += $failed;
        });

        return [$deleted, $photos, $laureates, $failures];
    }

    /**
     * @return array{0: int, 1: int} deleted laureates, deleted periods
     */
    private function deletePeriods(): array
    {
        $laureates = 0;
        $periods = 0;

        LaureatePeriod::query()->orderBy('id')->chunkById(200, function ($chunk) use (&$laureates, &$periods): void {
            $ids = $chunk->pluck('id')->all();

            DB::transaction(function () use ($ids, &$laureates, &$periods): void {
                // laureates.laureate_period_id is restrictOnDelete, so any
                // remaining laureates in these periods must go first.
                $laureates += Laureate::query()->whereIn('laureate_period_id', $ids)->delete();
                $periods += LaureatePeriod::query()->whereIn('id', $ids)->delete();
            });
        });

        // Any laureate not attached to a period (defensive) must not block
        // future imports; remove them too.
        $laureates += (int) Laureate::query()->delete();

        return [$laureates, $periods];
    }

    /**
     * @param  array<int, int>  $ids
     * @param  array<int, string>  $paths
     * @return array{0: int, 1: int}
     */
    private function removePhotos(array $ids, array $paths): array
    {
        $disk = Storage::disk(CodCreationService::DISK);
        $removed = 0;
        $failed = 0;

        foreach ($paths as $path) {
            try {
                if ($disk->exists($path) && $disk->delete($path)) {
                    $removed++;
                }
            } catch (Throwable $exception) {
                $this->warn('Photo not removed: '.$path);
                $failed++;
            }
        }

        // The photo folder itself goes with the COD, empty directories included.
        foreach ($ids as $id) {
            $disk->deleteDirectory('cods/'.$id);
        }

        return [$removed, $failed];
    }

    /**
     * @return array<int, string>
     */
    private function counterKeys(): array
    {
        return DB::table('app_settings')
            ->where('key', 'like', CodNumberGenerator::floorKeyPrefix().'%')
            ->pluck('key')
            ->all();
    }

    private function resetCounters(): int
    {
        return (int) DB::table('app_settings')
            ->where('key', 'like', CodNumberGenerator::floorKeyPrefix().'%')
            ->delete();
    }
}
