<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CodStatus;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Status codes are part of the state machine: only labels, colour, order and
 * active flag can be changed (architecture §5.1).
 */
class CodStatusController extends Controller
{
    public function index(): View
    {
        $statuses = CodStatus::query()->orderBy('sort_order')->orderBy('id')->get();

        return view('admin.cod-statuses.index', [
            'statuses' => $statuses,
            'title' => __('admin.cod_statuses'),
        ]);
    }

    public function update(Request $request, CodStatus $status): RedirectResponse
    {
        $validated = $request->validate([
            'name_fr' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        foreach (['name_en', 'name_ar'] as $field) {
            $validated[$field] = filled($validated[$field] ?? null) ? $validated[$field] : $validated['name_fr'];
        }

        $old = $status->getAttributes();

        DB::transaction(function () use ($status, $validated, $request, $old): void {
            $status->fill($validated)->save();
            app(AuditLogger::class)->log(
                'admin.cod_statuses.updated',
                $status,
                $request->user(),
                $old,
                $status->getAttributes(),
                $request,
            );
        });

        return back()->with('success', __('admin.common.updated'));
    }
}
