<?php

namespace App\Http\Controllers;

use App\Models\Cod;
use App\Services\CodSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CodSearchController extends Controller
{
    /**
     * AJAX search, envelope from architecture §5.3. Scoped by role in the service.
     */
    public function index(Request $request, CodSearchService $search): JsonResponse
    {
        $filters = $search->normalizeFilters($request->query());
        $page = $request->integer('page', 1);
        $paginator = $search->paginate($filters, $request->user(), $page);

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Cod $cod): array => $search->row($cod))->values(),
            'meta' => [
                'request_id' => (string) Str::uuid(),
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'error' => null,
        ]);
    }
}
