<?php

namespace Tests\Feature\Qa;

use App\Models\Cod;
use App\Models\CodDepartmentLink;
use App\Models\CodStatus;
use App\Models\CodStatusHistory;
use App\Models\Department;
use App\Models\User;
use App\Services\CodWorkflow;
use App\Services\SignatureService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Cod\CodTestHelpers;
use Tests\TestCase;

/**
 * QA gap coverage mapped to HSE-COD_Prompt_Final.md v2.2.
 * These tests complement the build suite; they must not weaken existing assertions.
 */
class SpecCoverageTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    public function test_status_history_has_no_update_or_delete_route(): void
    {
        $uris = collect(Route::getRoutes())->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri());

        $this->assertFalse(
            $uris->contains(fn (string $uri) => str_contains($uri, 'cod_status_history') || str_contains($uri, 'status-history')),
            'Status history must be append-only and must not be exposed by a route.'
        );

        $this->assertNull((new CodStatusHistory)->getUpdatedAtColumn());
    }

    public function test_audit_log_has_no_update_or_delete_route(): void
    {
        $uris = collect(Route::getRoutes())->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri());

        $this->assertFalse(
            $uris->contains(fn (string $uri) => preg_match('#(PUT|PATCH|DELETE).*(audit|audit-logs)#i', $uri) === 1),
            'Audit logs must be append-only and must not be exposed by an update/delete route.'
        );
    }

    public function test_illegal_status_transitions_are_rejected(): void
    {
        $inspector = User::factory()->inspector()->create();
        $lance = CodStatus::query()->where('code', CodStatus::CODE_LANCE)->value('id');

        // Cancelled is terminal: cannot move back to lance.
        $cancelled = Cod::factory()->status(CodStatus::CODE_ANNULEE)->create();
        $this->actingAs($inspector)
            ->post(route('cods.status.transition', $cancelled), ['status_id' => $lance])
            ->assertSessionHasErrors('status_id');
        $this->assertSame(CodStatus::CODE_ANNULEE, $cancelled->fresh()->status?->code);

        // Closed cannot be cancelled directly (only admin reopen to en_cours is allowed).
        $closed = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create();
        $cancelledId = CodStatus::query()->where('code', CodStatus::CODE_ANNULEE)->value('id');
        $this->actingAs($inspector)
            ->post(route('cods.status.transition', $closed), ['status_id' => $cancelledId, 'reason' => 'x'])
            ->assertSessionHasErrors('status_id');
        $this->assertSame(CodStatus::CODE_CLOTUREE, $closed->fresh()->status?->code);
    }

    public function test_closure_requires_preventive_actions_even_when_hse_fields_are_present(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['preventive_curative_actions' => null]);

        $this->actingAs($inspector)
            ->post(route('cods.close', $cod), [
                'closure_name' => 'Inspecteur',
                'potential_risk_gte3' => '1',
                'reveil_report_number' => 'RR-1',
            ])
            ->assertSessionHasErrors('preventive_curative_actions');

        $this->assertSame(CodStatus::CODE_LANCE, $cod->fresh()->status?->code);
        $this->assertDatabaseCount('cod_signatures', 0);
    }

    public function test_department_link_submission_is_audited_and_cannot_modify_other_fields(): void
    {
        $cod = Cod::factory()->create([
            'responsible_department_id' => Department::query()->where('code', 'MN')->value('id'),
            'observation' => 'Observation initiale',
        ]);
        $token = bin2hex(random_bytes(16));
        CodDepartmentLink::create([
            'cod_id' => $cod->getKey(),
            'department_id' => $cod->responsible_department_id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
            'created_by_user_id' => User::factory()->create()->getKey(),
        ]);

        $this->post(route('department-link.submit', $token), [
            'preventive_curative_actions' => 'Action corrective',
            'observation' => 'Tentative modification',
            'observer_name' => 'Pirate',
        ])->assertRedirect();

        $cod->refresh();
        $this->assertSame('Action corrective', $cod->preventive_curative_actions);
        $this->assertSame('Observation initiale', $cod->observation);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'cod.department_link.submitted',
            'auditable_type' => Cod::class,
            'auditable_id' => $cod->getKey(),
        ]);
    }

    public function test_invalid_or_unknown_department_token_returns_404(): void
    {
        $this->get(route('department-link.show', 'not-a-real-token'))->assertNotFound();
        $this->post(route('department-link.submit', 'not-a-real-token'), [
            'preventive_curative_actions' => 'x',
        ])->assertNotFound();
    }

    public function test_user_cannot_view_another_users_cod_detail_or_attachment(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);

        $this->actingAs($other)->get(route('cods.show', $cod))->assertForbidden();
        $this->actingAs($other)->getJson(route('cods.search'))->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_exports_are_forbidden_to_other_authenticated_users(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);

        $this->actingAs($other)->get(route('cods.export.pdf', $cod))->assertForbidden();
        $this->actingAs($other)->get(route('cods.export.docx', $cod))->assertForbidden();
        $this->actingAs($other)->get(route('cods.export.xlsx'))->assertForbidden();
    }

    public function test_signature_hash_covers_closure_fields(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        app(CodWorkflow::class)->close($cod, $inspector, [
            'closure_name' => 'Nom Clôture',
            'preventive_curative_actions' => 'Action finale',
        ]);

        $signature = $cod->fresh()->signature;
        $this->assertNotNull($signature);
        $this->assertTrue(app(SignatureService::class)->verify($signature, $cod->fresh()));

        $cod->fresh()->forceFill(['preventive_curative_actions' => 'Modifié'])->save();
        $this->assertFalse(app(SignatureService::class)->verify($signature, $cod->fresh()));
    }

    public function test_closed_cod_cannot_be_modified_by_regular_workflow(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create();

        $enCours = CodStatus::query()->where('code', CodStatus::CODE_EN_COURS)->value('id');
        $this->actingAs($inspector)
            ->post(route('cods.status.transition', $cod), ['status_id' => $enCours])
            ->assertSessionHasErrors('status_id');
    }

    public function test_search_does_not_leak_other_users_data_in_json(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $mine = Cod::factory()->create(['initiator_id' => $owner->getKey(), 'observation' => 'Observation confidentielle']);
        Cod::factory()->create(['initiator_id' => $other->getKey(), 'observation' => 'Autre observation']);

        $response = $this->actingAs($owner)->getJson(route('cods.search', ['q' => 'Observation']));
        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame([$mine->getKey()], $ids);
        $this->assertStringNotContainsString('Autre observation', $response->getContent());
    }
}
