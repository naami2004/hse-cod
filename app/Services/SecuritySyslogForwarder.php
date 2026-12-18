<?php

namespace App\Services;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * AUTH-ONLY dual-write of audit rows to the dedicated `security` syslog
 * channel (architecture study §2.1 reduced catalogue, §4, §5, §6.2).
 *
 * The catalogue is closed and contains exactly three actions:
 *   - auth.login.failed          -> warning (syslog severity 4)
 *   - auth.login.succeeded       -> notice  (syslog severity 5)
 *   - profile.password.changed   -> notice  (syslog severity 5)
 *
 * Nothing else is ever forwarded. The audit_logs row (written by
 * AuditLogger first) remains the source of truth: this forwarder is a
 * best-effort alerting copy, so every failure is swallowed and can never
 * break the business transaction or the audit write. Forwarding happens
 * synchronously immediately after the audit row is created; in the password
 * change flow the audit write is the last statement of its transaction.
 *
 * Forwarding is enabled only when BOTH gates are on: the `security`
 * channel env kill-switch (HSE_SECURITY_SYSLOG_ENABLED=true, see
 * config/logging.php) AND the `syslog_enabled` app setting (Administration
 * -> Settings). The default (either gate off) emits nothing. The setting
 * is read per forward via AppSetting::getValue() (forwarding volume is
 * low: auth events only) and read fail-safe: any DB error reads as
 * disabled and never throws.
 */
class SecuritySyslogForwarder
{
    /**
     * Closed catalogue: audit action => [PSR-3 level, result code].
     *
     * @var array<string, array{level: string, result: string}>
     */
    private const CATALOGUE = [
        'auth.login.failed' => ['level' => 'warning', 'result' => 'denied'],
        'auth.login.succeeded' => ['level' => 'notice', 'result' => 'granted'],
        'profile.password.changed' => ['level' => 'notice', 'result' => 'success'],
    ];

    /**
     * Closed set of login-failure reasons (LoginDeniedException). Any other
     * reason value is dropped from the forwarded line.
     *
     * @var list<string>
     */
    private const REASONS = [
        'invalid_credentials',
        'account_inactive',
        'no_mapped_role',
        'account_conflict',
    ];

    /** Maximum length of any single variable field (study §4.4). */
    private const FIELD_MAX = 100;

    /** Maximum byte length of the emitted application message (study §4.4). */
    private const MESSAGE_MAX_BYTES = 900;

    /**
     * Forward one audit row to syslog if its action is in the catalogue.
     * Total try/catch: this method never throws.
     */
    public function forward(AuditLog $audit): void
    {
        try {
            if (! $this->enabled()) {
                return;
            }

            $catalogue = self::CATALOGUE[$audit->action] ?? null;

            if ($catalogue === null) {
                return;
            }

            Log::channel('security')->log($catalogue['level'], $this->buildMessage($audit, $catalogue['result']));
        } catch (Throwable) {
            // Best-effort copy only: a broken syslog channel must never
            // break the audit write or the business operation (study §5).
        }
    }

    private function enabled(): bool
    {
        try {
            if (! (bool) config('logging.channels.security.enabled', false)) {
                return false;
            }

            // Second gate: the syslog_enabled app setting, read per forward.
            // Fail-safe: a DB error or missing row/table reads as disabled.
            $setting = AppSetting::getValue(AppSetting::KEY_SYSLOG_ENABLED, false);

            return filter_var($setting, FILTER_VALIDATE_BOOLEAN);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Stable single-line projection: allowlisted key="value" fields only.
     * session_id, old_values and any new_values key other than username /
     * reason are never read, so secrets/settings material cannot leak here.
     *
     * @param  array{level: string, result: string}  $catalogue
     */
    private function buildMessage(AuditLog $audit, string $result): string
    {
        $newValues = is_array($audit->new_values) ? $audit->new_values : [];

        $actorUsername = $this->usernameOfActor($audit);
        $username = $this->sanitize($newValues['username'] ?? null) ?? $actorUsername ?? '-';

        $fields = [
            'event' => $audit->action,
            'actor' => $actorUsername ?? 'anonymous',
            'actor_id' => $audit->actor_user_id !== null ? (string) $audit->actor_user_id : '-',
            'ip' => $this->sanitize($audit->ip_address) ?? '-',
            'username' => $username,
        ];

        $reason = $newValues['reason'] ?? null;
        if (is_string($reason) && in_array($reason, self::REASONS, true)) {
            $fields['reason'] = $reason;
        }

        $fields['result'] = $result;
        $fields['timestamp'] = now()->utc()->toIso8601ZuluString();

        $parts = ['hse-cod security'];
        foreach ($fields as $key => $value) {
            $parts[] = $key.'="'.$value.'"';
        }

        $message = implode(' ', $parts);

        return strlen($message) > self::MESSAGE_MAX_BYTES
            ? substr($message, 0, self::MESSAGE_MAX_BYTES)
            : $message;
    }

    /**
     * Username of the authenticated actor, when the audit row carries one.
     * actor_name on the row is a display name, so it is only a fallback for
     * a deleted account; syslog must attribute by username (study §4.2).
     */
    private function usernameOfActor(AuditLog $audit): ?string
    {
        if ($audit->actor_user_id === null) {
            return null;
        }

        $username = User::query()
            ->whereKey($audit->actor_user_id)
            ->value('username');

        if (is_string($username) && $username !== '') {
            return $this->sanitize($username);
        }

        return $this->sanitize($audit->actor_name);
    }

    /**
     * Sanitise one variable field for a quoted syslog value (study §4.3):
     * quotes, backslashes and CRLF/control characters become `_` (same
     * pattern as CodInternalAttachmentController::downloadName), invalid
     * UTF-8 is replaced, valid UTF-8 is kept, and the field is capped.
     * Returns null for missing/empty values.
     */
    private function sanitize(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = (string) $value;

        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        $value = preg_replace('/["\\\\\r\n\x00-\x1F\x7F]/u', '_', $value) ?? '';
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_strlen($value) > self::FIELD_MAX
            ? mb_substr($value, 0, self::FIELD_MAX)
            : $value;
    }
}
