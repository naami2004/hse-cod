<?php

namespace App\Http\Controllers;

use App\Models\Cod;
use App\Models\Department;
use App\Models\Site;
use App\Services\DashboardMetrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private readonly DashboardMetrics $metrics) {}

    /**
     * Home dashboard (spec §8.1). Advancement only, no objectives module.
     */
    public function index(Request $request): View
    {
        $filters = $this->metrics->normalizeFilters($request->query());
        $data = $this->metrics->metrics($filters);

        return view('dashboard.index', [
            'filters' => $filters,
            'kpis' => $data,
            'charts' => ['monthly' => $data['monthly'], 'by_status' => $data['by_status'], 'range' => $data['range']],
            'canViewAll' => (bool) $request->user()?->canViewAllCods(),
            'sites' => Site::query()->where('is_active', true)->orderBy('sort_order')->orderBy('code')->get(),
            'departments' => Department::query()->where('is_active', true)->orderBy('sort_order')->orderBy('code')->get(),
            'years' => $this->availableYears($filters['year']),
        ]);
    }

    /**
     * JSON KPI endpoint, AJAX envelope from architecture §5.3.
     */
    public function metrics(Request $request): JsonResponse
    {
        $filters = $this->metrics->normalizeFilters($request->query());

        return response()->json([
            'data' => $this->metrics->metrics($filters),
            'meta' => ['request_id' => (string) Str::uuid(), 'filters' => $filters],
            'error' => null,
        ]);
    }

    /**
     * @return list<int>
     */
    private function availableYears(int $selected): array
    {
        $years = Cod::query()
            ->select('number_year')
            ->distinct()
            ->pluck('number_year')
            ->map(static fn ($year): int => (int) $year)
            ->all();

        $years[] = (int) now()->year;
        $years[] = $selected;
        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }
}
