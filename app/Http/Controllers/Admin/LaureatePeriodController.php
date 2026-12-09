<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLaureatePeriodRequest;
use App\Models\Department;
use App\Models\LaureatePeriod;
use App\Models\Site;
use App\Services\AuditLogger;
use App\Services\LaureateElectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Laureate periods: list, creation and the election workspace (spec §7.3, §8.6).
 */
class LaureatePeriodController extends Controller
{
    public function index(Request $request, LaureateElectionService $election): View
    {
        $periods = LaureatePeriod::query()
            ->withCount('laureates')
            ->orderByDesc('year')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get();

        $selected = null;
        $winners = collect();
        $eligible = null;
        $filters = $election->normalizeFilters($request->query());

        if ($request->filled('period')) {
            $selected = LaureatePeriod::query()
                ->with([
                    'createdBy',
                    'laureates' => fn ($query) => $query
                        ->with(['cod.type', 'cod.site', 'cod.responsibleDepartment', 'cod.observerDepartment', 'selectedBy'])
                        ->orderBy('rank'),
                ])
                ->findOrFail((int) $request->query('period'));

            $winners = $selected->laureates;

            if (! $selected->is_closed) {
                $eligible = $election->eligible(
                    $selected,
                    $filters,
                    (int) $request->query('page', 1),
                )->withQueryString();
            }
        }

        return view('admin.laureates.index', [
            'title' => __('admin.laureates'),
            'periods' => $periods,
            'selected' => $selected,
            'winners' => $winners,
            'eligible' => $eligible,
            'filters' => $filters,
            'sites' => Site::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'departments' => Department::query()->where('is_active', true)->orderBy('sort_order')->get(),
        ]);
    }

    public function store(StoreLaureatePeriodRequest $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validated();
        $validated['created_by_user_id'] = $request->user()->getKey();

        $period = DB::transaction(function () use ($validated, $request, $audit): LaureatePeriod {
            $period = LaureatePeriod::query()->create($validated);

            $audit->log(
                'admin.laureates.period.created',
                $period,
                $request->user(),
                null,
                $validated,
                $request,
            );

            return $period;
        });

        return redirect()
            ->route('admin.laureates.index', ['period' => $period->getKey()])
            ->with('success', __('laureates.messages.period_created'));
    }
}
