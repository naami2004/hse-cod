<?php

namespace App\Http\Controllers;

use App\Exceptions\CodWorkflowException;
use App\Jobs\SendDepartmentNotificationJob;
use App\Models\Cod;
use App\Services\AuditLogger;
use App\Services\DepartmentLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generation and revocation of the department link (spec §8.8).
 * The plain token is flashed once; it is never stored in clear.
 */
class DepartmentLinkController extends Controller
{
    public function store(Request $request, Cod $cod, DepartmentLinkService $links): RedirectResponse
    {
        Gate::authorize('assign', $cod);

        try {
            ['link' => $link, 'token' => $token] = $links->issue($cod, $request->user(), $request);
        } catch (CodWorkflowException $exception) {
            return back()->withErrors(['department_id' => __($exception->translationKey)]);
        }

        return back()
            ->with('success', __('cod.department_link.created'))
            ->with('department_link_token', $token)
            ->with('department_link_expires_at', $link->expires_at?->toIso8601String());
    }

    public function revoke(Request $request, Cod $cod, DepartmentLinkService $links): RedirectResponse
    {
        Gate::authorize('assign', $cod);

        $link = $cod->departmentLinks()->whereNull('revoked_at')->latest('id')->first();

        abort_if($link === null, 404);

        $links->revoke($link, $request->user(), $request);

        return back()->with('success', __('cod.department_link.revoked'));
    }

    /**
     * Queue one notification e-mail per address configured on the COD's
     * responsible department. Manual only — never sent automatically.
     * The department-link URL (if any) is resolved by the job at send time,
     * so no token ever enters the queue payload.
     */
    public function sendDepartmentEmail(Request $request, Cod $cod): RedirectResponse
    {
        Gate::authorize('assign', $cod);

        $department = $cod->responsibleDepartment;

        if ($department === null) {
            return back()->with('warning', __('cod.department_link.assign_first'));
        }

        $addresses = $department->notificationEmailAddresses();

        if ($addresses === []) {
            return back()->with('warning', __('cod.department_link.no_recipients'));
        }

        $actor = $request->user();
        $locale = in_array($actor?->locale, ['fr', 'en', 'ar'], true) ? $actor->locale : 'fr';

        $dispatched = 0;

        foreach ($addresses as $email) {
            try {
                $pending = SendDepartmentNotificationJob::dispatch(
                    $cod->getKey(),
                    $department->getKey(),
                    $email,
                    $actor?->getKey(),
                    $locale,
                );

                // With a real queue, wait for the business transaction to
                // commit; the sync driver (tests) runs immediately.
                if (config('queue.default') !== 'sync') {
                    $pending->afterCommit();
                }

                // Flush the PendingDispatch now, inside the try/catch, so a
                // synchronous failure is contained here too.
                unset($pending);

                $dispatched++;
            } catch (Throwable $exception) {
                Log::error('cod.department_notification.dispatch_failed', [
                    'cod_id' => $cod->getKey(),
                    'department_id' => $department->getKey(),
                    'recipient_email' => $email,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        app(AuditLogger::class)->log(
            'cod.department_link.email_requested',
            $cod,
            $actor,
            null,
            ['department_id' => $department->getKey(), 'recipients_count' => $dispatched],
            $request,
        );

        return back()->with('success', __('cod.department_link.send_queued', ['count' => $dispatched]));
    }
}
