<?php

namespace App\Services;

use App\Exceptions\CodWorkflowException;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\CodStatusHistory;
use App\Models\Department;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * State machine of a COD (architecture §4). Every rule refuses by throwing a
 * CodWorkflowException carrying a translation key; the transaction rolls back.
 */
final class CodWorkflow
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SignatureService $signatures,
        private readonly CodNotifier $notifier,
    ) {}

    /**
     * Statuses this actor may move the COD to right now, closure excluded:
     * closing goes through close() because it also signs.
     *
     * @return array<int, CodStatus>
     */
    public function allowedTransitions(Cod $cod, User $actor): array
    {
        $current = $cod->status?->code;

        if ($current === null) {
            return [];
        }

        $codes = (array) config('cod.workflow.transitions.'.$current, []);

        return CodStatus::query()
            ->whereIn('code', $codes)
            ->where('code', '!=', CodStatus::CODE_CLOTUREE)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (CodStatus $status): bool => $this->isAllowed($current, $status->code, $actor))
            ->values()
            ->all();
    }

    public function canClose(Cod $cod, User $actor): bool
    {
        return $this->isAllowed($cod->status?->code, CodStatus::CODE_CLOTUREE, $actor)
            && ! $cod->signature()->exists();
    }

    /**
     * Manual status change (cancel, start, re-evaluate, admin reopen).
     */
    public function transition(Cod $cod, CodStatus $to, User $actor, ?string $reason = null, ?Request $request = null): Cod
    {
        if ($to->code === CodStatus::CODE_CLOTUREE) {
            throw new CodWorkflowException('cod.workflow.use_close');
        }

        return DB::transaction(function () use ($cod, $to, $actor, $reason, $request): Cod {
            $cod = $this->lock($cod);
            $from = $cod->status;
            $this->assertAllowed($from?->code, $to->code, $actor);

            if ($to->code === CodStatus::CODE_ANNULEE && trim((string) $reason) === '') {
                throw new CodWorkflowException('cod.workflow.reason_required');
            }

            if ($to->code === CodStatus::CODE_AFFECTEE && $cod->responsible_department_id === null) {
                throw new CodWorkflowException('cod.workflow.department_required');
            }

            $this->apply($cod, $to, $actor, $reason);

            $this->audit->log(
                'cod.status.changed',
                $cod,
                $actor,
                ['status' => $from?->code],
                ['status' => $to->code, 'reason' => $reason],
                $request,
            );

            return $cod;
        }, 3);
    }

    /**
     * Assigns the department in charge and moves the COD to `affectee`.
     *
     * @param  array<string, mixed>  $data
     */
    public function assign(Cod $cod, Department $department, User $actor, array $data = [], ?Request $request = null): Cod
    {
        return DB::transaction(function () use ($cod, $department, $actor, $data, $request): Cod {
            $cod = $this->lock($cod);

            if ($cod->status?->is_terminal) {
                throw new CodWorkflowException('cod.workflow.terminal');
            }

            $previousDepartment = $cod->responsible_department_id;

            $cod->forceFill([
                'responsible_department_id' => $department->getKey(),
                'preventive_curative_actions' => $this->filled($data, 'preventive_curative_actions') ?? $cod->preventive_curative_actions,
                'potential_risk_gte3' => array_key_exists('potential_risk_gte3', $data) ? (bool) $data['potential_risk_gte3'] : $cod->potential_risk_gte3,
                'reveil_report_number' => $this->filled($data, 'reveil_report_number') ?? $cod->reveil_report_number,
                'other_case' => array_key_exists('other_case', $data) ? (bool) $data['other_case'] : $cod->other_case,
                'other_case_details' => $this->filled($data, 'other_case_details') ?? $cod->other_case_details,
            ])->save();

            $target = CodStatus::query()->where('code', CodStatus::CODE_AFFECTEE)->firstOrFail();

            if ($cod->status_id !== $target->getKey()) {
                $this->assertAllowed($cod->status?->code, $target->code, $actor);
                $this->apply($cod, $target, $actor, null);
            }

            $this->audit->log(
                'cod.assigned',
                $cod,
                $actor,
                ['responsible_department_id' => $previousDepartment],
                ['responsible_department_id' => $department->getKey()],
                $request,
            );

            return $cod;
        }, 3);
    }

    /**
     * Closure with signature (architecture §4.3): preventive actions and a
     * signer are mandatory, and the signed snapshot must match the COD.
     *
     * @param  array<string, mixed>  $data
     */
    public function close(Cod $cod, User $actor, array $data, ?Request $request = null): Cod
    {
        return DB::transaction(function () use ($cod, $actor, $data, $request): Cod {
            $cod = $this->lock($cod);

            if ($cod->status?->is_terminal) {
                throw new CodWorkflowException('cod.workflow.terminal');
            }

            $target = CodStatus::query()->where('code', CodStatus::CODE_CLOTUREE)->firstOrFail();
            $this->assertAllowed($cod->status?->code, $target->code, $actor);

            if ($cod->signature()->exists()) {
                throw new CodWorkflowException('cod.workflow.already_signed');
            }

            $preventive = $this->filled($data, 'preventive_curative_actions') ?? $cod->preventive_curative_actions;
            $closureName = $this->filled($data, 'closure_name');

            if (trim((string) $preventive) === '' || $closureName === null) {
                throw new CodWorkflowException('cod.workflow.closure_incomplete');
            }

            $closedAt = Carbon::now();

            $cod->forceFill([
                'preventive_curative_actions' => $preventive,
                'responsible_department_id' => $cod->responsible_department_id ?? $data['responsible_department_id'] ?? null,
                'potential_risk_gte3' => array_key_exists('potential_risk_gte3', $data) ? (bool) $data['potential_risk_gte3'] : $cod->potential_risk_gte3,
                'reveil_report_number' => $this->filled($data, 'reveil_report_number') ?? $cod->reveil_report_number,
                'other_case' => array_key_exists('other_case', $data) ? (bool) $data['other_case'] : $cod->other_case,
                'other_case_details' => $this->filled($data, 'other_case_details') ?? $cod->other_case_details,
                'closure_name' => $closureName,
                'closed_at' => $closedAt,
                'closed_by_user_id' => $actor->getKey(),
            ])->save();

            $this->signatures->sign($cod, $actor, $closureName, $closedAt);
            $this->apply($cod, $target, $actor, $this->filled($data, 'reason'));

            $this->notifier->closed($cod, $actor);

            $this->audit->log(
                'cod.closed',
                $cod,
                $actor,
                null,
                [
                    'number' => $cod->number,
                    'closure_name' => $closureName,
                    'closed_at' => $closedAt->toIso8601String(),
                ],
                $request,
            );

            return $cod;
        }, 3);
    }

    /**
     * First meaningful HSE action starts the treatment (`lance` → `en_cours`).
     */
    public function startTreatmentIfNeeded(Cod $cod, User $actor, ?Request $request = null): Cod
    {
        if ($cod->status?->code !== CodStatus::CODE_LANCE) {
            return $cod;
        }

        $target = CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->firstOrFail();

        return DB::transaction(function () use ($cod, $actor, $target, $request): Cod {
            $cod = $this->lock($cod);
            $this->apply($cod, $target, $actor, null);

            $this->audit->log(
                'cod.status.changed',
                $cod,
                $actor,
                ['status' => CodStatus::CODE_LANCE],
                ['status' => $target->code, 'automatic' => true],
                $request,
            );

            return $cod;
        }, 3);
    }

    private function lock(Cod $cod): Cod
    {
        return Cod::query()->with('status')->lockForUpdate()->findOrFail($cod->getKey());
    }

    private function apply(Cod $cod, CodStatus $to, User $actor, ?string $reason): void
    {
        $from = $cod->status;

        $cod->forceFill(['status_id' => $to->getKey()])->save();

        $history = CodStatusHistory::create([
            'cod_id' => $cod->getKey(),
            'from_status_id' => $from?->getKey(),
            'to_status_id' => $to->getKey(),
            'actor_user_id' => $actor->getKey(),
            'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 500) : null,
        ]);

        $cod->setRelation('status', $to);

        // Notify the creator of the status change (skipped for their own
        // actions and for anonymous CODs inside the notifier).
        $this->notifier->statusChanged($cod, $history, $actor);
    }

    private function assertAllowed(?string $from, string $to, User $actor): void
    {
        if ($from === null) {
            throw new CodWorkflowException('cod.workflow.invalid_transition');
        }

        if (! in_array($to, (array) config('cod.workflow.transitions.'.$from, []), true)) {
            throw new CodWorkflowException('cod.workflow.invalid_transition');
        }

        if (! $this->isAllowed($from, $to, $actor)) {
            throw new CodWorkflowException('cod.workflow.admin_only');
        }
    }

    private function isAllowed(?string $from, string $to, User $actor): bool
    {
        if ($from === null || ! in_array($to, (array) config('cod.workflow.transitions.'.$from, []), true)) {
            return false;
        }

        foreach ((array) config('cod.workflow.admin_only_transitions', []) as $rule) {
            if (($rule['from'] ?? null) === $from && ($rule['to'] ?? null) === $to) {
                return $actor->isAdmin();
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function filled(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
