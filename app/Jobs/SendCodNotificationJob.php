<?php

namespace App\Jobs;

use App\Mail\CodNotificationMail;
use App\Models\AppSetting;
use App\Models\Cod;
use App\Models\CodStatusHistory;
use App\Models\Laureate;
use App\Models\LaureatePeriod;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one COD notification e-mail to one recipient. Queued so a mail
 * failure never blocks or fails the business operation; the queue retries
 * (3 attempts). Unique per (type, COD, recipient, history entry) so the
 * same event is never mailed twice to the same person; laureate thanks
 * mails are unique per (type, COD, recipient, laureate period) instead.
 */
class SendCodNotificationJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const TYPE_CREATOR_CREATED = 'creator_created';

    public const TYPE_CREATOR_STATUS = 'creator_status';

    public const TYPE_INSPECTORS_CREATED = 'inspectors_created';

    public const TYPE_ADMINS_CLOSED = 'admins_closed';

    public const TYPE_LAUREATE_THANKS = 'laureate_thanks';

    public int $tries = 3;

    public int $uniqueFor = 3600;

    public function __construct(
        public string $type,
        public int $codId,
        public int $userId,
        public ?int $historyId = null,
        public ?int $actorId = null,
        public ?int $laureatePeriodId = null,
    ) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function uniqueId(): string
    {
        if ($this->type === self::TYPE_LAUREATE_THANKS && $this->laureatePeriodId !== null) {
            return implode(':', [$this->type, $this->codId, $this->userId, 'period:'.$this->laureatePeriodId]);
        }

        return implode(':', [$this->type, $this->codId, $this->userId, $this->historyId ?? 'new']);
    }

    public static function toggleKey(string $type): string
    {
        return match ($type) {
            self::TYPE_CREATOR_CREATED, self::TYPE_CREATOR_STATUS => AppSetting::KEY_NOTIFY_CREATOR,
            self::TYPE_INSPECTORS_CREATED => AppSetting::KEY_NOTIFY_INSPECTORS,
            self::TYPE_ADMINS_CLOSED => AppSetting::KEY_NOTIFY_ADMINS,
            self::TYPE_LAUREATE_THANKS => AppSetting::KEY_NOTIFY_LAUREATE_THANKS,
            default => AppSetting::KEY_NOTIFY_CREATOR,
        };
    }

    public function handle(AuditLogger $audit): void
    {
        // The toggle is checked again at send time: changes apply immediately.
        if (! filter_var(AppSetting::getValue(SendCodNotificationJob::toggleKey($this->type), true), FILTER_VALIDATE_BOOLEAN)) {
            Log::info('cod.notification.skipped', [
                'type' => $this->type, 'cod_id' => $this->codId, 'user_id' => $this->userId, 'reason' => 'toggle_off',
            ]);

            return;
        }

        $cod = Cod::query()->with(['type', 'site', 'status'])->find($this->codId);
        $user = User::query()->find($this->userId);

        if ($cod === null || $user === null || trim((string) $user->email) === '') {
            Log::warning('cod.notification.skipped', [
                'type' => $this->type, 'cod_id' => $this->codId, 'user_id' => $this->userId, 'reason' => 'missing_recipient_or_cod',
            ]);

            return;
        }

        // Never mail the creator about a status change they made themselves.
        if ($this->type === self::TYPE_CREATOR_STATUS && $this->actorId !== null && $this->actorId === $user->getKey()) {
            Log::info('cod.notification.skipped', [
                'type' => $this->type, 'cod_id' => $this->codId, 'user_id' => $this->userId, 'reason' => 'self_status_change',
            ]);

            return;
        }

        $locale = in_array($user->locale, ['fr', 'en', 'ar'], true) ? $user->locale : 'fr';
        app()->setLocale($locale);

        $fromCode = null;
        $toCode = null;
        if ($this->type === self::TYPE_CREATOR_STATUS && $this->historyId !== null) {
            $history = CodStatusHistory::query()
                ->with(['fromStatus', 'toStatus'])
                ->find($this->historyId);
            $fromCode = $history?->fromStatus?->code;
            $toCode = $history?->toStatus?->code ?? $cod->status?->code;
        }

        $laureatePeriod = null;
        $laureateRank = null;
        if ($this->type === self::TYPE_LAUREATE_THANKS && $this->laureatePeriodId !== null) {
            $laureatePeriod = LaureatePeriod::query()->find($this->laureatePeriodId);
            $laureateRank = Laureate::query()
                ->where('laureate_period_id', $this->laureatePeriodId)
                ->where('cod_id', $cod->getKey())
                ->value('rank');
            $laureateRank = $laureateRank !== null ? (int) $laureateRank : null;
        }

        try {
            Mail::to($user->email)->send(new CodNotificationMail(
                cod: $cod,
                recipient: $user,
                type: $this->type,
                fromCode: $fromCode,
                toCode: $toCode,
                period: $laureatePeriod,
                rank: $laureateRank,
            ));

            Log::info('cod.notification.sent', [
                'type' => $this->type,
                'cod_id' => $cod->getKey(),
                'number' => $cod->number,
                'user_id' => $user->getKey(),
                'locale' => $locale,
            ]);

            $this->auditQuietly($audit, 'cod.notification.sent', $cod, [
                'type' => $this->type,
                'recipient_user_id' => $user->getKey(),
                'result' => 'sent',
                'locale' => $locale,
                ...($this->type === self::TYPE_LAUREATE_THANKS
                    ? ['laureate_period_id' => $this->laureatePeriodId, 'rank' => $laureateRank]
                    : []),
            ]);
        } catch (Throwable $exception) {
            Log::error('cod.notification.failed', [
                'type' => $this->type,
                'cod_id' => $cod->getKey(),
                'number' => $cod->number,
                'user_id' => $user->getKey(),
                'error' => $exception->getMessage(),
            ]);

            $this->auditQuietly($audit, 'cod.notification.failed', $cod, [
                'type' => $this->type,
                'recipient_user_id' => $user->getKey(),
                'result' => 'failed',
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'attempt' => $this->attempts(),
                ...($this->type === self::TYPE_LAUREATE_THANKS
                    ? ['laureate_period_id' => $this->laureatePeriodId, 'rank' => $laureateRank]
                    : []),
            ]);

            throw $exception;
        }
    }

    /**
     * Durable send log in the audit trail. Never let logging break sending.
     *
     * @param  array<string, mixed>  $values
     */
    private function auditQuietly(AuditLogger $audit, string $action, Cod $cod, array $values): void
    {
        try {
            $audit->log($action, $cod, null, null, $values);
        } catch (Throwable) {
            // Logging must never fail the notification flow.
        }
    }
}
