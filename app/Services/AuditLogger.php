<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Append-only audit trail (spec §8.9). Called inside the business transaction
 * so a rollback also drops the audit row.
 */
class AuditLogger
{
    public function log(
        string $action,
        ?Model $auditable = null,
        ?User $actor = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
    ): AuditLog {
        return AuditLog::create([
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
    }
}
