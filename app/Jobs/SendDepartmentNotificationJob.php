<?php

namespace App\Jobs;

use App\Mail\DepartmentNotificationMail;
use App\Models\Cod;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DepartmentLinkService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one department notification e-mail to one configured recipient.
 *
 * Manual only: dispatched by explicit button click, never automatically on
 * assignment. The payload carries ids and the recipient address only — the
 * department-link token is resolved at send time from the encrypted token
 * at rest and is never part of the job payload, logs or audit trail.
 * The recipient is re-checked against the department configuration at send
 * time, so an address removed after dispatch is never mailed.
 */
class SendDepartmentNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $codId,
        public int $departmentId,
        public string $recipientEmail,
        public ?int $actorId = null,
        public string $locale = 'fr',
    ) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function handle(AuditLogger $audit, DepartmentLinkService $links): void
    {
        $cod = Cod::query()->with(['type', 'site', 'status', 'responsibleDepartment'])->find($this->codId);
        $department = Department::query()->find($this->departmentId);

        $recipient = trim($this->recipientEmail);
        $stillConfigured = $department !== null && collect($department->notificationEmailAddresses())
            ->contains(fn (string $email): bool => mb_strtolower($email) === mb_strtolower($recipient));

        if ($cod === null || $department === null || ! $stillConfigured) {
            Log::warning('cod.department_notification.skipped', [
                'cod_id' => $this->codId,
                'department_id' => $this->departmentId,
                'recipient_email' => $recipient,
                'reason' => $cod === null || $department === null ? 'missing_cod_or_department' : 'recipient_no_longer_configured',
            ]);

            return;
        }

        $locale = in_array($this->locale, ['fr', 'en', 'ar'], true) ? $this->locale : 'fr';
        app()->setLocale($locale);

        // Resolved at send time: a link issued/revoked after dispatch is
        // reflected here, and the plain token never enters the payload.
        $link = $cod->activeDepartmentLink;
        $linkUrl = $link !== null ? $links->displayUrl($link) : null;

        $actor = $this->actorId !== null ? User::query()->find($this->actorId) : null;

        $values = [
            'department_id' => $department->getKey(),
            'recipient_email' => $recipient,
            'has_link' => $linkUrl !== null,
            'locale' => $locale,
        ];

        try {
            Mail::to($recipient)->send(new DepartmentNotificationMail($cod, $department, $linkUrl));

            Log::info('cod.department_notification.sent', [
                'cod_id' => $cod->getKey(),
                'number' => $cod->number,
                'department_id' => $department->getKey(),
                'recipient_email' => $recipient,
                'has_link' => $linkUrl !== null,
                'locale' => $locale,
            ]);

            $this->auditQuietly($audit, 'cod.department_notification.sent', $cod, $actor, [
                ...$values,
                'result' => 'sent',
            ]);
        } catch (Throwable $exception) {
            Log::error('cod.department_notification.failed', [
                'cod_id' => $cod->getKey(),
                'number' => $cod->number,
                'department_id' => $department->getKey(),
                'recipient_email' => $recipient,
                'error' => $exception->getMessage(),
            ]);

            $this->auditQuietly($audit, 'cod.department_notification.failed', $cod, $actor, [
                ...$values,
                'result' => 'failed',
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'attempt' => $this->attempts(),
            ]);

            throw $exception;
        }
    }

    /**
     * Durable send log in the audit trail. Never let logging break sending,
     * and never record the link URL or token here.
     *
     * @param  array<string, mixed>  $values
     */
    private function auditQuietly(AuditLogger $audit, string $action, Cod $cod, ?User $actor, array $values): void
    {
        try {
            $audit->log($action, $cod, $actor, null, $values);
        } catch (Throwable) {
            // Logging must never fail the notification flow.
        }
    }
}
