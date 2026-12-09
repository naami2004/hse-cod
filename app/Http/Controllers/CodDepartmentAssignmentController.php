<?php

namespace App\Http\Controllers;

use App\Exceptions\CodWorkflowException;
use App\Http\Requests\AssignCodDepartmentRequest;
use App\Models\Cod;
use App\Models\Department;
use App\Services\CodWorkflow;
use Illuminate\Http\RedirectResponse;

/**
 * Assigns the department in charge and moves the COD to `affectee`
 * (architecture §4.2, §4.3).
 */
class CodDepartmentAssignmentController extends Controller
{
    public function store(
        AssignCodDepartmentRequest $request,
        Cod $cod,
        CodWorkflow $workflow,
    ): RedirectResponse {
        $department = Department::query()->findOrFail($request->validated('department_id'));

        try {
            $workflow->assign($cod, $department, $request->user(), $request->validated(), $request);
        } catch (CodWorkflowException $exception) {
            return back()->withInput()->withErrors(['department_id' => __($exception->translationKey)]);
        }

        return back()->with('success', __('cod.workflow.assigned'));
    }
}
