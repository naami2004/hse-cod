<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Append-only audit trail (spec §8.9). Called inside the business transaction
 * so a rollback also drops the audit row.
 *
 * After the row is created, auth-catalogue actions are dual-written to the
 * syslog `security` channel by SecuritySyslogForwarder. The forwarder is
 * best-effort (total try/catch, disabled by default): it can never break
 * the audit write or the caller's transaction.
 */
class AuditLogger
{
    public function __construct(
        private readonly SecuritySyslogForwarder $securityForwarder,
    ) {}

    public function log(
        string $action,
        ?Model $auditable = null,
        ?User $actor = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
    ): AuditLog {
        $audit = AuditLog::create([
            'actor_user_id' => $actor?->getKey(),
            'actor_name' => $actor?->display_name,
            'action' => $action,
            'auditable_type' => $auditable !== null ? $auditable::class : 'system',
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $request?->ip(),
            'session_id' => $request?->hasSession() ? $request->session()->getId() : null,
        ]);

        // Audit row first (source of truth), syslog copy second. Belt and
        // braces over the forwarder's own try/catch: forwarding must never
        // break the caller's transaction (study §5).
        try {
            $this->securityForwarder->forward($audit);
        } catch (\Throwable) {
            // Swallowed: losing the syslog copy must cost nothing else.
        }

        return $audit;
    }
}
