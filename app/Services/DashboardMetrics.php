<?php

namespace App\Services;

use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\Department;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Dashboard KPIs (spec §8.1): advancement = (closed + cancelled) / created.
 *
 * The global, TFT and HMD cards only follow the year and the period; the
 * custom card and the breakdown also follow the site and department filters.
 * An empty denominator is reported as `null`, never as a misleading 0 %.
 * Only aggregates leave this class, never a COD row.
 */
final class DashboardMetrics
{
    public const PERIODS = ['annual', 'semester', 'month', 'custom'];

    public const GROUPS = ['site', 'department'];

    /**
     * @param  array<string, mixed>  $input
     * @return array{year: int, period: string, semester: int, month: int, from: string|null, to: string|null, site_id: int|null, department_id: int|null, group: string}
     */
    public function normalizeFilters(array $input): array
    {
        $year = $this->int($input['year'] ?? null);
        $period = in_array($input['period'] ?? null, self::PERIODS, true) ? $input['period'] : 'annual';
        $from = $this->date($input['from'] ?? null);
        $to = $this->date($input['to'] ?? null);

        // A custom period needs both bounds in order; otherwise fall back to the year.
        if ($period === 'custom' && ($from === null || $to === null || $from > $to)) {
            $period = 'annual';
            $from = $to = null;
        }

        return [
            'year' => $year !== null && $year >= 2000 && $year <= 2100 ? $year : (int) now()->year,
            'period' => $period,
            'semester' => $this->int($input['semester'] ?? null) === 2 ? 2 : 1,
            'month' => min(12, max(1, $this->int($input['month'] ?? null) ?? (int) now()->month)),
            'from' => $period === 'custom' ? $from : null,
            'to' => $period === 'custom' ? $to : null,
            'site_id' => $this->int($input['site_id'] ?? null),
            'department_id' => $this->int($input['department_id'] ?? null),
            'group' => in_array($input['group'] ?? null, self::GROUPS, true) ? $input['group'] : 'site',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters  normalised filters
     * @return array<string, mixed>
     */
    public function metrics(array $filters): array
    {
        [$start, $end] = $this->range($filters);

        $statuses = CodStatus::query()->orderBy('sort_order')->get();
        $terminal = [
            'closed' => $statuses->firstWhere('code', CodStatus::CODE_CLOTUREE)?->getKey(),
            'cancelled' => $statuses->firstWhere('code', CodStatus::CODE_ANNULEE)?->getKey(),
        ];

        $siteIds = Site::query()->whereIn('code', ['TFT', 'HMD'])->pluck('id', 'code');

        $cards = [
            'global' => $this->summary($this->base($start, $end), $terminal),
            'tft' => $this->summary($this->base($start, $end)->where('site_id', $siteIds['TFT'] ?? 0), $terminal),
            'hmd' => $this->summary($this->base($start, $end)->where('site_id', $siteIds['HMD'] ?? 0), $terminal),
            'custom' => $this->summary($this->filtered($filters, $start, $end), $terminal),
        ];

        $statusCounts = $this->filtered($filters, $start, $end)
            ->selectRaw('status_id, COUNT(*) as total')
            ->groupBy('status_id')
            ->pluck('total', 'status_id');

        return [
            'range' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
            'cards' => $cards,
            'breakdown' => $this->breakdown($filters, $start, $end, $terminal),
            'by_status' => $statuses->map(fn (CodStatus $status): array => [
                'id' => $status->getKey(),
                'code' => $status->code,
                'label' => $status->displayName(),
                'color' => (string) $status->color,
                'total' => (int) ($statusCounts[$status->getKey()] ?? 0),
            ])->all(),
            'monthly' => $this->monthly($filters),
        ];
    }

    /**
     * Pure formula, kept public for unit testing.
     */
    public function advancement(int $created, int $closed, int $cancelled): ?float
    {
        if ($created <= 0) {
            return null;
        }

        return round((($closed + $cancelled) / $created) * 100, 1);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public function range(array $filters): array
    {
        $year = (int) $filters['year'];

        return match ($filters['period']) {
            'semester' => $filters['semester'] === 2
                ? [Carbon::create($year, 7, 1)->startOfDay(), Carbon::create($year, 12, 31)->endOfDay()]
                : [Carbon::create($year, 1, 1)->startOfDay(), Carbon::create($year, 6, 30)->endOfDay()],
            'month' => [
                Carbon::create($year, (int) $filters['month'], 1)->startOfDay(),
                Carbon::create($year, (int) $filters['month'], 1)->endOfMonth(),
            ],
            'custom' => [
                Carbon::parse($filters['from'])->startOfDay(),
                Carbon::parse($filters['to'])->endOfDay(),
            ],
            default => [Carbon::create($year, 1, 1)->startOfDay(), Carbon::create($year, 12, 31)->endOfDay()],
        };
    }

    private function base(Carbon $start, Carbon $end): Builder
    {
        return Cod::query()->whereBetween('created_at', [$start, $end]);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filtered(array $filters, Carbon $start, Carbon $end): Builder
    {
        $query = $this->base($start, $end);

        if ($filters['site_id'] !== null) {
            $query->where('site_id', $filters['site_id']);
        }

        if ($filters['department_id'] !== null) {
            $query->where('responsible_department_id', $filters['department_id']);
        }

        return $query;
    }

    /**
     * @param  array{closed: int|null, cancelled: int|null}  $terminal
     * @return array{created: int, closed: int, cancelled: int, pending: int, advancement: float|null}
     */
    private function summary(Builder $query, array $terminal): array
    {
        $counts = $query
            ->selectRaw('status_id, COUNT(*) as total')
            ->groupBy('status_id')
            ->pluck('total', 'status_id');

        return $this->summarize($counts->all(), $terminal);
    }

    /**
     * @param  array<int|string, int|string>  $counts  status id => total
     * @param  array{closed: int|null, cancelled: int|null}  $terminal
     * @return array{created: int, closed: int, cancelled: int, pending: int, advancement: float|null}
     */
    private function summarize(array $counts, array $terminal): array
    {
        $created = (int) array_sum($counts);
        $closed = (int) ($counts[$terminal['closed']] ?? 0);
        $cancelled = (int) ($counts[$terminal['cancelled']] ?? 0);

        return [
            'created' => $created,
            'closed' => $closed,
            'cancelled' => $cancelled,
            'pending' => $created - $closed - $cancelled,
            'advancement' => $this->advancement($created, $closed, $cancelled),
        ];
    }

    /**
     * One row per site, or per department in charge (plus "unassigned").
     *
     * @param  array<string, mixed>  $filters
     * @param  array{closed: int|null, cancelled: int|null}  $terminal
     * @return list<array<string, mixed>>
     */
    private function breakdown(array $filters, Carbon $start, Carbon $end, array $terminal): array
    {
        $column = $filters['group'] === 'department' ? 'responsible_department_id' : 'site_id';

        $grouped = [];

        $rows = $this->filtered($filters, $start, $end)
            ->selectRaw($column.' as group_id, status_id, COUNT(*) as total')
            ->groupBy($column, 'status_id')
            ->get();

        foreach ($rows as $row) {
            $grouped[$row->group_id ?? 0][$row->status_id] = (int) $row->total;
        }

        $references = $filters['group'] === 'department'
            ? Department::query()->orderBy('sort_order')->orderBy('code')->get()
            : Site::query()->orderBy('sort_order')->orderBy('code')->get();

        $result = [];

        foreach ($references as $reference) {
            $counts = $grouped[$reference->getKey()] ?? [];

            // Inactive or unused references only clutter the table.
            if ($counts === [] && ! $reference->is_active) {
                continue;
            }

            $result[] = ['label' => $reference->displayName(), 'unassigned' => false] + $this->summarize($counts, $terminal);
        }

        if (isset($grouped[0])) {
            $result[] = ['label' => null, 'unassigned' => true] + $this->summarize($grouped[0], $terminal);
        }

        return $result;
    }

    /**
     * Created CODs per month of the selected year, with the same site and
     * department filters as the custom card.
     *
     * @param  array<string, mixed>  $filters
     * @return array{labels: list<string>, created: list<int>, total: int}
     */
    private function monthly(array $filters): array
    {
        $year = (int) $filters['year'];
        $start = Carbon::create($year, 1, 1)->startOfDay();
        $end = Carbon::create($year, 12, 31)->endOfDay();

        $rows = $this->filtered($filters, $start, $end)
            ->selectRaw('MONTH(created_at) as month_number, COUNT(*) as total')
            ->groupBy('month_number')
            ->pluck('total', 'month_number');

        $labels = [];
        $created = [];

        for ($month = 1; $month <= 12; $month++) {
            $labels[] = Carbon::create($year, $month, 1)->locale(app()->getLocale())->isoFormat('MMM');
            $created[] = (int) ($rows[$month] ?? 0);
        }

        return ['labels' => $labels, 'created' => $created, 'total' => array_sum($created)];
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
