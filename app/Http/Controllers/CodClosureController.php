<?php

namespace App\Http\Controllers;

use App\Exceptions\CodWorkflowException;
use App\Http\Requests\CloseCodRequest;
use App\Models\Cod;
use App\Services\CodWorkflow;
use Illuminate\Http\RedirectResponse;

/**
 * Closure with signature (spec §8.6, architecture §4.3). The service enforces
 * the mandatory preventive actions and the signed snapshot.
 */
class CodClosureController extends Controller
{
    public function store(CloseCodRequest $request, Cod $cod, CodWorkflow $workflow): RedirectResponse
    {
        try {
            $workflow->close($cod, $request->user(), $request->validated(), $request);
        } catch (CodWorkflowException $exception) {
            return back()->withInput()->withErrors(['closure_name' => __($exception->translationKey)]);
        }

        return redirect()
            ->route('cods.show', $cod)
            ->with('success', __('cod.workflow.closed', ['number' => $cod->number]));
    }
}
