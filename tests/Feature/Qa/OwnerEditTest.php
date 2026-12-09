<?php

namespace Tests\Feature\Qa;

use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Cod\CodTestHelpers;
use Tests\TestCase;

/**
 * Owner edit window (spec §8.2): "L'utilisateur peut modifier sa COD
 * uniquement tant qu'elle est au statut `lance` et avant le traitement HSE.
 * Ensuite, elle est en lecture seule pour lui."
 */
class OwnerEditTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    public function test_the_owner_opens_the_edit_form_with_the_existing_values(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create([
            'initiator_id' => $owner->getKey(),
            'observation' => 'Observation initiale à corriger',
        ]);
        $cod->load('location');

        $this->actingAs($owner)
            ->get(route('cods.edit', $cod))
            ->assertOk()
            ->assertSee('Observation initiale à corriger')
            ->assertSee($cod->location->displayName())
            ->assertSee(route('cods.update', $cod), false)
            ->assertSee('Modifier la COD');
    }

    public function test_the_owner_updates_the_fields_without_changing_the_number_or_status(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $number = $cod->number;

        $this->actingAs($owner)
            ->put(route('cods.update', $cod), $this->validPayload([
                'observation' => 'Observation corrigée par son auteur.',
                'hse_informed' => '0',
                'improvement_proposal' => '',
            ]))
            ->assertRedirect(route('cods.show', $cod))
            ->assertSessionHasNoErrors();

        $cod->refresh();
        $this->assertSame('Observation corrigée par son auteur.', $cod->observation);
        $this->assertFalse($cod->hse_informed);
        $this->assertNull($cod->improvement_proposal);
        $this->assertSame($number, $cod->number);
        $this->assertSame(CodStatus::CODE_LANCE, $cod->status?->code);

        $this->assertSame(1, AuditLog::query()
            ->where('action', 'cod.updated')
            ->where('auditable_id', $cod->getKey())
            ->count());
    }

    public function test_the_owner_cannot_forge_protected_fields_through_the_update_payload(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $number = $cod->number;
        $statusId = $cod->status_id;

        $this->actingAs($owner)->put(route('cods.update', $cod), $this->validPayload([
            'observation' => 'Mise à jour légitime.',
            'number' => 'COD-1999-9999',
            'status_id' => CodStatus::query()->where('code', CodStatus::CODE_CLOTUREE)->value('id'),
            'initiator_id' => User::factory()->create()->getKey(),
            'is_anonymous' => true,
        ]));

        $cod->refresh();
        $this->assertSame($number, $cod->number);
        $this->assertSame($statusId, $cod->status_id);
        $this->assertSame($owner->getKey(), $cod->initiator_id);
        $this->assertFalse($cod->is_anonymous);
    }

    public function test_another_user_cannot_edit_the_cod(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $before = $cod->observation;

        $this->actingAs($other)->get(route('cods.edit', $cod))->assertForbidden();
        $this->actingAs($other)->put(route('cods.update', $cod), $this->validPayload([
            'observation' => 'Tentative non autorisée.',
        ]))->assertForbidden();

        $this->assertSame($before, $cod->fresh()->observation);
    }

    public function test_an_inspector_cannot_edit_a_cod_they_do_not_own(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create();

        $this->actingAs($inspector)->get(route('cods.edit', $cod))->assertForbidden();
    }

    public function test_the_edit_window_closes_as_soon_as_hse_starts_the_treatment(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_AFFECTEE)->create(['initiator_id' => $owner->getKey()]);
        $before = $cod->observation;

        $this->actingAs($owner)->get(route('cods.edit', $cod))->assertForbidden();
        $this->actingAs($owner)->put(route('cods.update', $cod), $this->validPayload([
            'observation' => 'Modification trop tardive.',
        ]))->assertForbidden();

        $this->assertSame($before, $cod->fresh()->observation);
    }

    public function test_a_closed_cod_cannot_be_edited(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create(['initiator_id' => $owner->getKey()]);

        $this->actingAs($owner)->get(route('cods.edit', $cod))->assertForbidden();
    }

    public function test_an_anonymous_cod_can_never_be_edited(): void
    {
        $user = User::factory()->create();
        $cod = Cod::factory()->anonymous()->create();

        $this->actingAs($user)->get(route('cods.edit', $cod))->assertForbidden();
    }

    public function test_a_guest_is_redirected_to_the_login_page(): void
    {
        $cod = Cod::factory()->create();

        $this->get(route('cods.edit', $cod))->assertRedirect(route('login'));
    }

    public function test_an_unknown_identifier_returns_404_not_500(): void
    {
        $owner = User::factory()->create();

        $this->actingAs($owner)->get('/cods/999999/edit')->assertNotFound();
        $this->actingAs($owner)->put('/cods/999999', $this->validPayload())->assertNotFound();
    }

    public function test_the_creation_rules_still_apply_on_update(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create([
            'initiator_id' => $owner->getKey(),
            'observation' => 'Observation d’origine.',
        ]);

        $this->actingAs($owner)
            ->from(route('cods.edit', $cod))
            ->put(route('cods.update', $cod), $this->validPayload([
                'observation' => str_repeat('a', 301),
                'observer_name' => '',
            ]))
            ->assertRedirect(route('cods.edit', $cod))
            ->assertSessionHasErrors(['observation', 'observer_name']);

        $this->assertSame('Observation d’origine.', $cod->fresh()->observation);
    }

    public function test_the_edit_button_is_offered_only_to_the_owner(): void
    {
        $owner = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        $href = route('cods.edit', $cod);

        $this->actingAs($owner)->get(route('cods.show', $cod))->assertOk()->assertSee($href, false);
        $this->actingAs($inspector)->get(route('cods.show', $cod))->assertOk()->assertDontSee($href, false);
    }

    public function test_a_location_from_another_site_is_still_rejected_on_update(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);

        $otherLocation = Location::query()
            ->where('site_id', '!=', $cod->site_id)
            ->where('is_active', true)
            ->firstOrFail();

        $this->actingAs($owner)
            ->from(route('cods.edit', $cod))
            ->put(route('cods.update', $cod), $this->validPayload([
                'location_id' => $otherLocation->getKey(),
            ]))
            ->assertRedirect(route('cods.edit', $cod))
            ->assertSessionHasErrors('location_id');
    }
}
