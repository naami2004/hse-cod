<?php

namespace App\Http\Controllers;

use App\Models\LaureatePeriod;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public laureates page: every authenticated user sees the winners by period
 * (spec §8.6), latest period first by end date. Election stays admin-only.
 */
class LaureatePublicController extends Controller
{
    public function index(Request $request): View
    {
        $periods = LaureatePeriod::query()
            ->with([
                'laureates' => fn ($query) => $query
                    ->with(['cod.type', 'cod.site', 'cod.responsibleDepartment', 'cod.observerDepartment', 'selectedBy'])
                    ->orderBy('rank'),
            ])
            ->when($request->filled('year'), fn ($query) => $query->where('year', (int) $request->query('year')))
            ->orderByDesc('end_date')
            ->orderByDesc('start_date')
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();

        $years = LaureatePeriod::query()
            ->select('year')
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year');

        return view('laureates.index', [
            'periods' => $periods,
            'years' => $years,
            'year' => $request->filled('year') ? (int) $request->query('year') : null,
        ]);
    }
}
