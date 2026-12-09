<?php

namespace Tests\Feature\Cod;

use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\CodStatusHistory;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * State machine rules (architecture §4.2, §4.3).
 */
class CodWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_inspector_moves_a_launched_cod_to_in_progress(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)
            ->post(route('cods.status.transition', $cod), [
                'status_id' => CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->value('id'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(CodStatus::CODE_EN_COURS, $cod->fresh()->status?->code);
        $this->assertDatabaseHas('cod_status_history', [
            'cod_id' => $cod->getKey(),
            'to_status_id' => CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->value('id'),
            'actor_user_id' => $inspector->getKey(),
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'cod.status.changed', 'auditable_id' => $cod->getKey()]);
    }

    public function test_cancelling_requires_a_reason(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)
            ->post(route('cods.status.transition', $cod), [
                'status_id' => CodStatus::query()->where('code', CodStatus::CODE_ANNULEE)->value('id'),
            ])
            ->assertSessionHasErrors('status_id');

        $this->assertSame(CodStatus::CODE_LANCE, $cod->fresh()->status?->code);
    }

    public function test_cancelling_with_a_reason_is_recorded(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)
            ->post(route('cods.status.transition', $cod), [
                'status_id' => CodStatus::query()->where('code', CodStatus::CODE_ANNULEE)->value('id'),
                'reason' => 'Doublon avec COD-2026-0001.',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(CodStatus::CODE_ANNULEE, $cod->fresh()->status?->code);
        $this->assertDatabaseHas('cod_status_history', [
            'cod_id' => $cod->getKey(),
            'reason' => 'Doublon avec COD-2026-0001.',
        ]);
    }

    public function test_plain_user_cannot_change_the_status(): void
    {
        $user = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $user->getKey()]);

        $this->actingAs($user)
            ->post(route('cods.status.transition', $cod), [
                'status_id' => CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->value('id'),
            ])
            ->assertForbidden();

        $this->assertSame(CodStatus::CODE_LANCE, $cod->fresh()->status?->code);
    }

    public function test_assignment_sets_the_department_and_moves_to_assigned(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();
        $department = Department::query()->where('code', 'MN')->firstOrFail();

        $this->actingAs($inspector)
            ->post(route('cods.assign-department', $cod), [
                'department_id' => $department->getKey(),
                'preventive_curative_actions' => 'Remplacer le joint.',
            ])
            ->assertSessionHasNoErrors();

        $cod->refresh();
        $this->assertSame(CodStatus::CODE_AFFECTEE, $cod->status?->code);
        $this->assertSame($department->getKey(), $cod->responsible_department_id);
        $this->assertSame('Remplacer le joint.', $cod->preventive_curative_actions);
    }

    public function test_closure_requires_the_actions_and_the_signer_name(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['preventive_curative_actions' => null]);

        $this->actingAs($inspector)
            ->post(route('cods.close', $cod), [])
            ->assertSessionHasErrors(['closure_name', 'preventive_curative_actions']);

        $this->assertSame(CodStatus::CODE_LANCE, $cod->fresh()->status?->code);
        $this->assertDatabaseCount('cod_signatures', 0);
    }

    public function test_closure_closes_the_cod_and_signs_it(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)
            ->post(route('cods.close', $cod), [
                'closure_name' => 'A. Inspecteur',
                'preventive_curative_actions' => 'Consigne mise à jour.',
            ])
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHasNoErrors();

        $cod->refresh();
        $this->assertSame(CodStatus::CODE_CLOTUREE, $cod->status?->code);
        $this->assertNotNull($cod->closed_at);
        $this->assertSame('A. Inspecteur', $cod->closure_name);
        $this->assertSame('A. Inspecteur', $cod->signature?->signer_name);
    }

    public function test_reopening_a_closed_cod_is_admin_only(): void
    {
        $inspector = User::factory()->inspector()->create();
        $admin = User::factory()->admin()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create();
        $target = CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->value('id');

        $this->actingAs($inspector)
            ->post(route('cods.status.transition', $cod), ['status_id' => $target])
            ->assertSessionHasErrors('status_id');

        $this->assertSame(CodStatus::CODE_CLOTUREE, $cod->fresh()->status?->code);

        $this->actingAs($admin)
            ->post(route('cods.status.transition', $cod), ['status_id' => $target, 'reason' => 'Réouverture auditée.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(CodStatus::CODE_EN_COURS, $cod->fresh()->status?->code);
    }

    public function test_status_history_is_append_only(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)->post(route('cods.status.transition', $cod), [
            'status_id' => CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->value('id'),
        ]);
        $this->actingAs($inspector)->post(route('cods.status.transition', $cod), [
            'status_id' => CodStatus::query()->where('code', CodStatus::CODE_ANNULEE)->value('id'),
            'reason' => 'Annulation après vérification.',
        ]);

        // The factory bypasses the creation service, so only the two accepted
        // transitions are written; each one appends and never rewrites.
        $this->assertSame(2, CodStatusHistory::query()->where('cod_id', $cod->getKey())->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'cod.status.changed')->where('auditable_id', $cod->getKey())->count());
    }

    public function test_a_comment_starts_the_treatment(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)
            ->post(route('cods.comments.store', $cod), ['body' => 'Prise en charge HSE.'])
            ->assertSessionHasNoErrors();

        $this->assertSame(CodStatus::CODE_EN_COURS, $cod->fresh()->status?->code);
        $this->assertDatabaseHas('cod_comments', ['cod_id' => $cod->getKey(), 'body' => 'Prise en charge HSE.']);
    }

    public function test_a_plain_user_cannot_comment(): void
    {
        $user = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $user->getKey()]);

        $this->actingAs($user)
            ->post(route('cods.comments.store', $cod), ['body' => 'Tentative.'])
            ->assertForbidden();

        $this->assertDatabaseCount('cod_comments', 0);
    }

    public function test_the_detail_page_exposes_the_workflow_only_to_hse_roles(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create([
            'initiator_id' => $owner->getKey(),
            'responsible_department_id' => Department::query()->where('code', 'MN')->value('id'),
        ]);

        $this->actingAs($owner)->get(route('cods.show', $cod))
            ->assertOk()
            ->assertDontSee(route('cods.status.transition', $cod))
            ->assertDontSee(route('cods.close', $cod))
            ->assertDontSee(route('cods.department-link.store', $cod));

        $this->actingAs(User::factory()->inspector()->create())->get(route('cods.show', $cod))
            ->assertOk()
            ->assertSee(__('cod.workflow.title'))
            ->assertSee(route('cods.status.transition', $cod))
            ->assertSee(route('cods.assign-department', $cod))
            ->assertSee(route('cods.close', $cod))
            ->assertSee(route('cods.department-link.store', $cod))
            ->assertSee(__('cod.department_link.title'));
    }
}
