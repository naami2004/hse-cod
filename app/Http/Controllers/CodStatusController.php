<?php

namespace App\Http\Controllers;

use App\Exceptions\CodWorkflowException;
use App\Http\Requests\TransitionCodStatusRequest;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Services\CodWorkflow;
use Illuminate\Http\RedirectResponse;

/**
 * Manual status change by an HSE inspector or an administrator
 * (architecture §4.2). Closure has its own route because it also signs.
 */
class CodStatusController extends Controller
{
    public function store(TransitionCodStatusRequest $request, Cod $cod, CodWorkflow $workflow): RedirectResponse
    {
        $status = CodStatus::query()->findOrFail($request->validated('status_id'));

        try {
            $workflow->transition(
                $cod,
                $status,
                $request->user(),
                $request->validated('reason'),
                $request,
            );
        } catch (CodWorkflowException $exception) {
            return back()->withInput()->withErrors(['status_id' => __($exception->translationKey)]);
        }

        return back()->with('success', __('cod.workflow.status_changed'));
    }
}
