<?php

namespace App\Services;

use App\Models\Cod;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Filtered, role-scoped COD search (spec §8.3). A `user` only ever sees the
 * CODs they created; inspectors and admins see every COD, anonymous included.
 */
final class CodSearchService
{
    public const PER_PAGE = 25;

    private const SORTS = [
        'number' => ['number_year', 'number_seq'],
        'observed_date' => ['observed_date', 'observed_time'],
        'created_at' => ['created_at', 'id'],
    ];

    /**
     * @param  array<string, mixed>  $input
     * @return array{number: string|null, status_id: int|null, site_id: int|null, location_id: int|null, department_id: int|null, from: string|null, to: string|null, q: string|null, sort: string, dir: string}
     */
    public function normalizeFilters(array $input): array
    {
        $sort = is_string($input['sort'] ?? null) && isset(self::SORTS[$input['sort']]) ? $input['sort'] : 'number';
        $dir = ($input['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return [
            'number' => $this->text($input['number'] ?? null, 32),
            'status_id' => $this->int($input['status_id'] ?? null),
            'site_id' => $this->int($input['site_id'] ?? null),
            'location_id' => $this->int($input['location_id'] ?? null),
            'department_id' => $this->int($input['department_id'] ?? null),
            'from' => $this->date($input['from'] ?? null),
            'to' => $this->date($input['to'] ?? null),
            'q' => $this->text($input['q'] ?? null, 100),
            'sort' => $sort,
            'dir' => $dir,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  normalised filters
     */
    public function query(array $filters, User $user): Builder
    {
        $query = Cod::query()->with(['type', 'status', 'site', 'location', 'observerDepartment', 'responsibleDepartment']);

        if (! $user->canViewAllCods()) {
            $query->where('initiator_id', $user->getKey());
        }

        if ($filters['number'] !== null) {
            $query->where('number', 'like', '%'.$this->escapeLike($filters['number']).'%');
        }

        foreach (['status_id', 'site_id', 'location_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where($column, $filters[$column]);
            }
        }

        if ($filters['department_id'] !== null) {
            $query->where(function (Builder $inner) use ($filters): void {
                $inner->where('responsible_department_id', $filters['department_id'])
                    ->orWhere('observer_department_id', $filters['department_id']);
            });
        }

        if ($filters['from'] !== null) {
            $query->whereDate('observed_date', '>=', $filters['from']);
        }

        if ($filters['to'] !== null) {
            $query->whereDate('observed_date', '<=', $filters['to']);
        }

        if ($filters['q'] !== null) {
            $like = '%'.$this->escapeLike($filters['q']).'%';

            $query->where(function (Builder $inner) use ($like): void {
                foreach (['observation', 'immediate_corrective_actions', 'improvement_proposal', 'preventive_curative_actions', 'observer_name', 'location_free_text'] as $column) {
                    $inner->orWhere($column, 'like', $like);
                }
            });
        }

        foreach (self::SORTS[$filters['sort']] as $column) {
            $query->orderBy($column, $filters['dir']);
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters, User $user, int $page = 1): LengthAwarePaginator
    {
        return $this->query($filters, $user)->paginate(self::PER_PAGE, ['*'], 'page', max(1, $page));
    }

    /**
     * One table row for the AJAX list. Labels follow the current locale.
     *
     * @return array<string, mixed>
     */
    public function row(Cod $cod): array
    {
        return [
            'id' => $cod->getKey(),
            'number' => $cod->number,
            'url' => route('cods.show', $cod),
            'type' => $cod->type?->displayName(),
            'status' => [
                'code' => $cod->status?->code,
                'label' => $cod->status?->displayName(),
                'color' => $cod->status?->color,
            ],
            'site' => $cod->site?->displayName(),
            'location' => $cod->location?->displayName() ?? $cod->location_free_text,
            'observed_date' => $cod->observed_date?->format('d/m/Y'),
            'observed_time' => substr((string) $cod->observed_time, 0, 5),
            'observer' => $cod->is_anonymous ? null : $cod->observer_name,
            'is_anonymous' => (bool) $cod->is_anonymous,
            'department' => $cod->responsibleDepartment?->displayName() ?? $cod->observerDepartment?->displayName(),
        ];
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

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', trim($value));

            return $date->format('Y-m-d') === trim($value) ? $date->toDateString() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
