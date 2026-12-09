<?php

namespace App\Services;

use App\Exceptions\DuplicateWinnerException;
use App\Exceptions\IneligibleCodException;
use App\Exceptions\PeriodClosedException;
use App\Exceptions\WinnerLimitExceededException;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\Laureate;
use App\Models\LaureatePeriod;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Manual laureate election (spec §7.3, §8.6).
 *
 * Eligible CODs are non-cancelled (lance, en cours, affectee or cloturee),
 * non-anonymous CODs whose observed date falls inside the period. A COD can
 * be elected once, a period holds three winners at most and a closed period
 * is immutable until an admin reopens it.
 */
final class LaureateElectionService
{
    public const MAX_WINNERS = 3;

    public const PER_PAGE = 10;

    /**
     * @param  array<string, mixed>  $input
     * @return array{q: string|null, site_id: int|null, department_id: int|null, type_id: int|null}
     */
    public function normalizeFilters(array $input): array
    {
        return [
            'q' => $this->text($input['q'] ?? null, 100),
            'site_id' => $this->int($input['site_id'] ?? null),
            'department_id' => $this->int($input['department_id'] ?? null),
            'type_id' => $this->int($input['type_id'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  normalised filters
     */
    public function eligibleQuery(LaureatePeriod $period, array $filters = []): Builder
    {
        $statusIds = CodStatus::query()
            ->whereIn('code', [
                CodStatus::CODE_LANCE,
                CodStatus::CODE_EN_COURS,
                CodStatus::CODE_AFFECTEE,
                CodStatus::CODE_CLOTUREE,
            ])
            ->pluck('id');

        $query = Cod::query()
            ->with(['type', 'status', 'site', 'location', 'responsibleDepartment', 'observerDepartment'])
            ->whereIn('status_id', $statusIds)
            ->where('is_anonymous', false)
            ->whereDate('observed_date', '>=', $period->start_date->toDateString())
            ->whereDate('observed_date', '<=', $period->end_date->toDateString());

        if (($filters['q'] ?? null) !== null) {
            $like = '%'.$this->escapeLike((string) $filters['q']).'%';

            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('number', 'like', $like)
                    ->orWhere('observation', 'like', $like)
                    ->orWhere('observer_name', 'like', $like)
                    ->orWhere('location_free_text', 'like', $like);
            });
        }

        foreach (['site_id', 'type_id'] as $column) {
            if (($filters[$column] ?? null) !== null) {
                $query->where($column, $filters[$column]);
            }
        }

        if (($filters['department_id'] ?? null) !== null) {
            $query->where(function (Builder $inner) use ($filters): void {
                $inner->where('responsible_department_id', $filters['department_id'])
                    ->orWhere('observer_department_id', $filters['department_id']);
            });
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function eligible(LaureatePeriod $period, array $filters = [], int $page = 1): LengthAwarePaginator
    {
        return $this->eligibleQuery($period, $filters)
            ->orderByDesc('observed_date')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', max(1, $page));
    }

    public function addWinner(LaureatePeriod $period, Cod $cod, User $actor): Laureate
    {
        $this->assertModifiable($period);

        if (! $this->eligibleQuery($period)->whereKey($cod->getKey())->exists()) {
            throw new IneligibleCodException;
        }

        if ($period->laureates()->where('cod_id', $cod->getKey())->exists()) {
            throw new DuplicateWinnerException;
        }

        if ($period->laureates()->count() >= self::MAX_WINNERS) {
            throw new WinnerLimitExceededException;
        }

        return $period->laureates()->create([
            'cod_id' => $cod->getKey(),
            'rank' => $this->nextRank($period),
            'selected_by_user_id' => $actor->getKey(),
            'selected_at' => now(),
        ]);
    }

    public function removeWinner(LaureatePeriod $period, Laureate $laureate): void
    {
        $this->assertModifiable($period);

        if ((int) $laureate->laureate_period_id !== (int) $period->getKey()) {
            throw new IneligibleCodException('laureates.errors.not_in_period');
        }

        $laureate->delete();
        $this->resequence($period);
    }

    /**
     * Persist the winner order; `$winnerIds` is the full ordered list and
     * ranks are reassigned 1..n.
     *
     * @param  list<int|string>  $winnerIds
     */
    public function save(LaureatePeriod $period, array $winnerIds): void
    {
        $this->assertModifiable($period);

        $winnerIds = array_values(array_map('intval', $winnerIds));
        $winnerIds = array_values(array_unique($winnerIds));

        if (count($winnerIds) > self::MAX_WINNERS) {
            throw new WinnerLimitExceededException;
        }

        $existing = $period->laureates()->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (array_diff($existing, $winnerIds) !== []) {
            throw new IneligibleCodException('laureates.errors.incomplete_selection');
        }

        if (array_diff($winnerIds, $existing) !== []) {
            throw new IneligibleCodException('laureates.errors.not_in_period');
        }

        $this->reorder($period, $winnerIds);
    }

    public function closePeriod(LaureatePeriod $period): void
    {
        if ($period->is_closed) {
            throw new PeriodClosedException('laureates.errors.already_closed');
        }

        $period->forceFill(['is_closed' => true, 'closed_at' => now()])->save();
    }

    public function deletePeriod(LaureatePeriod $period): void
    {
        if ($period->is_closed) {
            throw new PeriodClosedException('laureates.errors.period_closed');
        }

        $period->delete();
    }

    public function reopenPeriod(LaureatePeriod $period): void
    {
        if (! $period->is_closed) {
            throw new PeriodClosedException('laureates.errors.not_closed');
        }

        $period->forceFill(['is_closed' => false, 'closed_at' => null])->save();
    }

    private function assertModifiable(LaureatePeriod $period): void
    {
        if ($period->is_closed) {
            throw new PeriodClosedException;
        }
    }

    private function nextRank(LaureatePeriod $period): int
    {
        $used = $period->laureates()->pluck('rank')->map(fn ($rank) => (int) $rank)->all();

        foreach (range(1, self::MAX_WINNERS) as $rank) {
            if (! in_array($rank, $used, true)) {
                return $rank;
            }
        }

        throw new WinnerLimitExceededException;
    }

    private function resequence(LaureatePeriod $period): void
    {
        $ids = $period->laureates()
            ->orderBy('rank')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->reorder($period, $ids);
    }

    /**
     * `laureates` has a unique `(laureate_period_id, rank)` index, so a direct
     * reassignment can collide when two rows swap places. Ranks are parked on a
     * free offset first, then written to their final value inside the caller's
     * transaction.
     *
     * @param  list<int>  $orderedIds  final rank order, 1..n
     */
    private function reorder(LaureatePeriod $period, array $orderedIds): void
    {
        $offset = 100;

        foreach ($orderedIds as $index => $id) {
            $period->laureates()->whereKey($id)->update(['rank' => $offset + $index]);
        }

        foreach ($orderedIds as $index => $id) {
            $period->laureates()->whereKey($id)->update(['rank' => $index + 1]);
        }
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = mb_substr(trim($value), 0, $max);

        return $value === '' ? null : $value;
    }

    private function int(mixed $value): ?int
    {
        return is_scalar($value) && ctype_digit((string) $value) ? (int) $value : null;
    }
}
