<?php

namespace App\Http\Controllers\Public;

use App\Exceptions\CodWorkflowException;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitDepartmentActionsRequest;
use App\Models\CodDepartmentLink;
use App\Services\DepartmentLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Account-less department page (spec §8.8). A valid signed token opens a
 * limited preview of one COD and the only writable field is the
 * preventive/curative actions text.
 */
class DepartmentCodController extends Controller
{
    public function show(string $token, DepartmentLinkService $links): View
    {
        $link = $this->resolve($token, $links);

        $links->touch($link);

        $cod = $link->cod;
        $cod->load(['type', 'status', 'site', 'location', 'responsibleDepartment']);

        return view('department.show', [
            'token' => $token,
            'link' => $link,
            'cod' => $cod,
            'maxLength' => (int) config('cod.text_max_length', 300),
        ]);
    }

    public function submit(
        SubmitDepartmentActionsRequest $request,
        string $token,
        DepartmentLinkService $links,
    ): RedirectResponse {
        $link = $this->resolve($token, $links);

        try {
            $links->submit($link, (string) $request->validated('preventive_curative_actions'), $request);
        } catch (CodWorkflowException $exception) {
            return back()->withInput()->withErrors([
                'preventive_curative_actions' => __($exception->translationKey),
            ]);
        }

        return redirect()
            ->route('department-link.show', $token)
            ->with('success', __('cod.department_link.submitted'));
    }

    private function resolve(string $token, DepartmentLinkService $links): CodDepartmentLink
    {
        $link = $links->resolve($token);

        abort_if($link === null, 404);

        return $link;
    }
}
