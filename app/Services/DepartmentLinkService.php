<?php

namespace App\Services;

use App\Exceptions\CodWorkflowException;
use App\Models\Cod;
use App\Models\CodDepartmentLink;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Secure account-less department link (spec §8.8, architecture §7.3).
 *
 * Only the SHA-256 hash of the plain token is used for lookup, so a database
 * dump cannot be replayed as a working link. The plain token is also stored
 * encrypted at rest (Crypt::encryptString, APP_KEY) so privileged viewers
 * (HSE inspectors/administrators) can see the link URL again on the COD page;
 * it is never stored in plain text and only ever decrypted server-side for
 * those viewers. A link is bound to one COD and one department, expires
 * after a fixed delay and can be revoked at any time by an HSE inspector
 * or an administrator.
 */
final class DepartmentLinkService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Issue a new link for the COD's responsible department.
     *
     * A previous active link is revoked first: at most one live link exists
     * per COD, which keeps the "copy the link" flow predictable.
     *
     * @return array{link: CodDepartmentLink, token: string}
     */
    public function issue(Cod $cod, User $actor, ?Request $request = null): array
    {
        $departmentId = $cod->responsible_department_id;

        if ($departmentId === null) {
            throw new CodWorkflowException('cod.department_link.department_required');
        }

        return DB::transaction(function () use ($cod, $departmentId, $actor, $request): array {
            $cod = Cod::query()->lockForUpdate()->findOrFail($cod->getKey());

            CodDepartmentLink::query()
                ->where('cod_id', $cod->getKey())
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $token = bin2hex(random_bytes((int) config('cod.department_link.token_bytes', 32)));

            $link = CodDepartmentLink::create([
                'cod_id' => $cod->getKey(),
                'department_id' => $departmentId,
                'token_hash' => $this->hash($token),
                'token_encrypted' => Crypt::encryptString($token),
                'expires_at' => now()->addDays((int) config('cod.department_link.ttl_days', 28)),
                'created_by_user_id' => $actor->getKey(),
            ]);

            $this->audit->log(
                'cod.department_link.issued',
                $cod,
                $actor,
                null,
                ['department_id' => $departmentId, 'expires_at' => $link->expires_at?->toIso8601String()],
                $request,
            );

            return ['link' => $link, 'token' => $token];
        }, 3);
    }

    public function revoke(CodDepartmentLink $link, User $actor, ?Request $request = null): void
    {
        DB::transaction(function () use ($link, $actor, $request): void {
            $link = CodDepartmentLink::query()->lockForUpdate()->findOrFail($link->getKey());

            if ($link->revoked_at === null) {
                $link->forceFill(['revoked_at' => now()])->save();
            }

            $this->audit->log(
                'cod.department_link.revoked',
                $link->cod,
                $actor,
                null,
                ['department_id' => $link->department_id],
                $request,
            );
        }, 3);
    }

    /**
     * Resolve a plain token to a usable link, or null when it is unknown,
     * revoked, expired or bound to a closed/cancelled COD.
     */
    public function resolve(string $token): ?CodDepartmentLink
    {
        if ($token === '') {
            return null;
        }

        $link = CodDepartmentLink::query()
            ->with(['cod.status', 'department'])
            ->where('token_hash', $this->hash($token))
            ->first();

        if ($link === null || $link->revoked_at !== null || $link->expires_at->isPast()) {
            return null;
        }

        if ($link->cod === null || ($link->cod->status?->is_terminal ?? false)) {
            return null;
        }

        return $link;
    }

    /**
     * Rebuild the shareable URL from the token stored encrypted at rest.
     *
     * Decrypts server-side only; intended for privileged COD viewers
     * (HSE inspectors/administrators). Returns null when there is nothing
     * displayable: a legacy link issued before token_encrypted existed, an
     * empty ciphertext, or a ciphertext that no longer decrypts (e.g. after
     * APP_KEY rotation). The link itself keeps resolving via its hash.
     */
    public function displayUrl(CodDepartmentLink $link): ?string
    {
        $encrypted = $link->token_encrypted;

        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            $token = Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            return null;
        }

        if ($token === '') {
            return null;
        }

        return route('department-link.show', $token);
    }

    /**
     * Record a visit without touching the COD itself.
     */
    public function touch(CodDepartmentLink $link): void
    {
        $now = now();

        $link->forceFill([
            'first_accessed_at' => $link->first_accessed_at ?? $now,
            'last_accessed_at' => $now,
        ])->save();

        $this->audit->log(
            'cod.department_link.viewed',
            $link->cod,
            null,
            null,
            ['department_id' => $link->department_id],
        );
    }

    /**
     * A department only ever writes the preventive/curative actions field.
     */
    public function submit(CodDepartmentLink $link, string $actions, ?Request $request = null): void
    {
        $actions = trim($actions);

        if ($actions === '') {
            throw new CodWorkflowException('cod.department_link.actions_required');
        }

        DB::transaction(function () use ($link, $actions, $request): void {
            $link = CodDepartmentLink::query()->lockForUpdate()->findOrFail($link->getKey());
            $cod = Cod::query()->lockForUpdate()->findOrFail($link->cod_id);

            if ($cod->status?->is_terminal ?? false) {
                throw new CodWorkflowException('cod.workflow.terminal');
            }

            $previous = $cod->preventive_curative_actions;

            $cod->forceFill(['preventive_curative_actions' => $actions])->save();
            $link->forceFill(['submitted_at' => now(), 'last_accessed_at' => now()])->save();

            $this->audit->log(
                'cod.department_link.submitted',
                $cod,
                null,
                ['preventive_curative_actions' => $previous],
                ['preventive_curative_actions' => $actions, 'department_id' => $link->department_id],
                $request,
            );
        }, 3);
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
