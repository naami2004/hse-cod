<?php

namespace App\Services;

use App\Jobs\SendCodNotificationJob;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatusHistory;
use App\Models\LaureatePeriod;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Dispatches COD notification e-mails (queued, one job per recipient).
 * The per-type toggles live in `app_settings` and are checked both here,
 * before dispatch, and again in the job at send time. Every dispatch is
 * wrapped so a mail/queue failure can never break the business operation.
 */
final class CodNotifier
{
    public function created(Cod $cod): void
    {
        $creator = $this->creatorOf($cod);

        if ($creator !== null) {
            $this->dispatchTo(SendCodNotificationJob::TYPE_CREATOR_CREATED, $cod, collect([$creator]));
        }

        // Inspectors get the new-COD notice, except the creator themselves
        // (who already received the creator notice above).
        $inspectors = $this->recipientsByRole('hse_inspector')
            ->reject(fn (User $user): bool => $creator !== null && $user->getKey() === $creator->getKey());

        $this->dispatchTo(SendCodNotificationJob::TYPE_INSPECTORS_CREATED, $cod, $inspectors);
    }

    public function statusChanged(Cod $cod, CodStatusHistory $history, User $actor): void
    {
        $creator = $this->creatorOf($cod);

        if ($creator === null || $creator->getKey() === $actor->getKey()) {
            return;
        }

        $this->dispatchTo(
            SendCodNotificationJob::TYPE_CREATOR_STATUS,
            $cod,
            collect([$creator]),
            $history,
            $actor
        );
    }

    public function closed(Cod $cod, User $actor): void
    {
        $admins = $this->recipientsByRole('admin')
            ->reject(fn (User $user): bool => $user->getKey() === $actor->getKey());

        $this->dispatchTo(SendCodNotificationJob::TYPE_ADMINS_CLOSED, $cod, $admins);
    }

    /**
     * Thank-you mails to each winner's COD initiator when a period closes.
     * Best effort: any failure is logged and swallowed so closing the period
     * never fails because of mail. Winners already thanked for this period
     * (a previous close, recorded by the job's sent audit row) are skipped.
     */
    public function periodClosed(LaureatePeriod $period): void
    {
        try {
            $laureates = $period->laureates()
                ->with('cod.initiator')
                ->orderBy('rank')
                ->get();

            foreach ($laureates as $laureate) {
                $cod = $laureate->cod;

                if ($cod === null) {
                    continue;
                }

                $recipient = $this->creatorOf($cod);

                if ($recipient === null) {
                    continue;
                }

                if ($this->alreadyThanked($cod, $recipient, $period)) {
                    continue;
                }

                $this->dispatchTo(
                    SendCodNotificationJob::TYPE_LAUREATE_THANKS,
                    $cod,
                    collect([$recipient]),
                    null,
                    null,
                    (int) $period->getKey(),
                );
            }
        } catch (Throwable $exception) {
            Log::error('cod.laureate_thanks.dispatch_failed', [
                'laureate_period_id' => $period->getKey(),
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function alreadyThanked(Cod $cod, User $recipient, LaureatePeriod $period): bool
    {
        $rows = AuditLog::query()
            ->where('action', 'cod.notification.sent')
            ->where('auditable_type', Cod::class)
            ->where('auditable_id', $cod->getKey())
            ->get();

        foreach ($rows as $row) {
            $values = is_array($row->new_values) ? $row->new_values : [];

            if (($values['type'] ?? null) === SendCodNotificationJob::TYPE_LAUREATE_THANKS
                && (int) ($values['recipient_user_id'] ?? 0) === (int) $recipient->getKey()
                && (int) ($values['laureate_period_id'] ?? 0) === (int) $period->getKey()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    private function dispatchTo(
        string $type,
        Cod $cod,
        Collection $recipients,
        ?CodStatusHistory $history = null,
        ?User $actor = null,
        ?int $laureatePeriodId = null,
    ): void {
        if (! filter_var(AppSetting::getValue(SendCodNotificationJob::toggleKey($type), true), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        foreach ($recipients as $recipient) {
            if (trim((string) $recipient->email) === '' || ! $recipient->is_active) {
                continue;
            }

            try {
                $pending = SendCodNotificationJob::dispatch(
                    $type,
                    $cod->getKey(),
                    $recipient->getKey(),
                    $history?->getKey(),
                    $actor?->getKey(),
                    $laureatePeriodId,
                );

                // With a real queue, wait for the business transaction to
                // commit; the sync driver (tests) runs immediately.
                if (config('queue.default') !== 'sync') {
                    $pending->afterCommit();
                }

                // Flush the PendingDispatch now, inside the try/catch, so a
                // synchronous failure is contained here too.
                unset($pending);
            } catch (Throwable $exception) {
                Log::error('cod.notification.dispatch_failed', [
                    'type' => $type,
                    'cod_id' => $cod->getKey(),
                    'user_id' => $recipient->getKey(),
                    'laureate_period_id' => $laureatePeriodId,
                    'error' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function creatorOf(Cod $cod): ?User
    {
        if ($cod->is_anonymous || $cod->initiator_id === null) {
            return null;
        }

        return $cod->initiator ?? User::query()->find($cod->initiator_id);
    }

    /**
     * @return Collection<int, User>
     */
    private function recipientsByRole(string $role): Collection
    {
        return User::query()
            ->where('role', $role)
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->get();
    }
}
