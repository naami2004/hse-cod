<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCodCommentRequest;
use App\Models\Cod;
use App\Services\AuditLogger;
use App\Services\CodWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Internal HSE comment (spec §8.4). The first comment also starts the
 * treatment (`lance` → `en_cours`, architecture §4.2).
 */
class CodCommentController extends Controller
{
    public function store(
        StoreCodCommentRequest $request,
        Cod $cod,
        CodWorkflow $workflow,
        AuditLogger $audit,
    ): RedirectResponse {
        DB::transaction(function () use ($request, $cod, $workflow, $audit): void {
            $comment = $cod->comments()->create([
                'user_id' => $request->user()->getKey(),
                'body' => (string) $request->validated('body'),
            ]);

            $workflow->startTreatmentIfNeeded($cod, $request->user(), $request);

            $audit->log(
                'cod.comment.created',
                $cod,
                $request->user(),
                null,
                ['comment_id' => $comment->getKey()],
                $request,
            );
        }, 3);

        return back()->with('success', __('cod.workflow.comment_added'));
    }
}
