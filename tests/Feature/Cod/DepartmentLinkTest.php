<?php

namespace Tests\Feature\Cod;

use App\Models\Cod;
use App\Models\CodDepartmentLink;
use App\Models\CodStatus;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Account-less department link (spec §8.8, architecture §7.3).
 */
class DepartmentLinkTest extends TestCase
{
    use RefreshDatabase;

    private function assignedCod(): Cod
    {
        return Cod::factory()->create([
            'responsible_department_id' => Department::query()->where('code', 'MN')->value('id'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array{0: CodDepartmentLink, 1: string}
     */
    private function makeLink(Cod $cod, array $overrides = []): array
    {
        $token = bin2hex(random_bytes(16));

        $link = CodDepartmentLink::create(array_merge([
            'cod_id' => $cod->getKey(),
            'department_id' => $cod->responsible_department_id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
            'created_by_user_id' => User::factory()->create()->getKey(),
        ], $overrides));

        return [$link, $token];
    }

    public function test_inspector_generates_a_link_and_only_the_hash_and_encrypted_token_are_stored(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = $this->assignedCod();

        $response = $this->actingAs($inspector)
            ->post(route('cods.department-link.store', $cod))
            ->assertSessionHasNoErrors();

        $token = $response->getSession()->get('department_link_token');
        $this->assertIsString($token);

        $link = CodDepartmentLink::query()->sole();
        $this->assertSame(hash('sha256', $token), $link->token_hash);
        $this->assertNotSame($token, $link->token_hash);
        $this->assertNotEmpty($link->token_encrypted);
        $this->assertSame($token, Crypt::decryptString($link->token_encrypted));
        $this->assertStringNotContainsString($token, (string) $link->token_encrypted);
        $this->assertArrayNotHasKey('token_encrypted', $link->toArray());
        $this->assertTrue($link->expires_at->isFuture());
    }

    public function test_the_link_url_remains_visible_on_a_later_visit(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = $this->assignedCod();

        $response = $this->actingAs($inspector)
            ->post(route('cods.department-link.store', $cod))
            ->assertSessionHasNoErrors();

        $token = $response->getSession()->get('department_link_token');
        $this->assertIsString($token);
        $url = route('department-link.show', $token);

        // First visit: the URL comes from the session flash of the issue.
        $this->actingAs($inspector)
            ->get(route('cods.show', $cod))
            ->assertOk()
            ->assertSee($url, false);

        // The flash has aged out by now: the URL must come from the
        // token stored encrypted at rest.
        $this->actingAs($inspector)
            ->get(route('cods.show', $cod))
            ->assertOk()
            ->assertSee($url, false);

        // The plain token itself is never stored verbatim.
        $row = DB::table('cod_department_links')->where('cod_id', $cod->getKey())->first();
        $this->assertNotNull($row);
        $this->assertStringNotContainsString($token, (string) json_encode($row));
    }

    public function test_a_link_without_encrypted_token_shows_no_url(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = $this->assignedCod();
        [, $token] = $this->makeLink($cod, ['token_encrypted' => null]);

        $this->actingAs($inspector)
            ->get(route('cods.show', $cod))
            ->assertOk()
            ->assertSee(__('cod.department_link.regenerate_hint'))
            ->assertDontSee(route('department-link.show', $token), false);
    }

    public function test_a_plain_user_cannot_see_the_department_link_url(): void
    {
        $owner = User::factory()->create();
        $cod = $this->assignedCod();
        $cod->forceFill(['initiator_id' => $owner->getKey()])->save();
        [$link, $token] = $this->makeLink($cod->fresh());
        $link->forceFill(['token_encrypted' => Crypt::encryptString($token)])->save();

        $this->actingAs($owner)
            ->get(route('cods.show', $cod))
            ->assertOk()
            ->assertDontSee(route('department-link.show', $token), false);
    }

    public function test_a_valid_link_opens_a_limited_preview(): void
    {
        $cod = $this->assignedCod();
        [, $token] = $this->makeLink($cod);

        $this->get(route('department-link.show', $token))
            ->assertOk()
            ->assertSee($cod->number)
            ->assertSee($cod->observation)
            ->assertDontSee(__('cod.show.comments_title'));
    }

    public function test_guest_selected_locale_applies_to_the_department_link_page(): void
    {
        // The locale switcher stores the choice in the session (first source
        // resolved by SetLocale); the account-less department page must honour
        // it like /login and the anonymous form do instead of the French default.
        $cod = $this->assignedCod();
        [, $token] = $this->makeLink($cod);

        $this->withSession(['locale' => 'ar'])
            ->get(route('department-link.show', $token))
            ->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('cod.department_link.page_title', ['number' => $cod->number], 'ar'));
    }

    public function test_an_expired_link_is_rejected(): void
    {
        $cod = $this->assignedCod();
        [, $token] = $this->makeLink($cod, ['expires_at' => now()->subDay()]);

        $this->get(route('department-link.show', $token))->assertNotFound();
    }

    public function test_a_revoked_link_is_rejected(): void
    {
        $cod = $this->assignedCod();
        [, $token] = $this->makeLink($cod, ['revoked_at' => now()]);

        $this->get(route('department-link.show', $token))->assertNotFound();
    }

    public function test_a_link_on_a_closed_cod_is_rejected(): void
    {
        $cod = $this->assignedCod()->load('status');
        $cod->forceFill(['status_id' => CodStatus::query()->where('code', CodStatus::CODE_CLOTUREE)->value('id')])->save();

        [, $token] = $this->makeLink($cod->fresh());

        $this->get(route('department-link.show', $token))->assertNotFound();
    }

    public function test_an_unknown_token_returns_404(): void
    {
        $this->get(route('department-link.show', str_repeat('a', 32)))->assertNotFound();
    }

    public function test_the_department_can_only_submit_the_preventive_actions(): void
    {
        $cod = $this->assignedCod();
        [, $token] = $this->makeLink($cod);
        $originalObservation = $cod->observation;

        $this->post(route('department-link.submit', $token), [
            'preventive_curative_actions' => 'Remplacer la vanne.',
            'observation' => 'Texte non autorisé.',
        ])
            ->assertRedirect(route('department-link.show', $token))
            ->assertSessionHasNoErrors();

        $cod->refresh();
        $this->assertSame('Remplacer la vanne.', $cod->preventive_curative_actions);
        $this->assertSame($originalObservation, $cod->observation);
        $this->assertNotNull(CodDepartmentLink::query()->sole()->submitted_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'cod.department_link.submitted']);
    }

    public function test_the_actions_are_required_on_submission(): void
    {
        $cod = $this->assignedCod();
        [, $token] = $this->makeLink($cod);

        $this->post(route('department-link.submit', $token), [
            'preventive_curative_actions' => '   ',
        ])->assertSessionHasErrors('preventive_curative_actions');

        $this->assertNull(CodDepartmentLink::query()->sole()->submitted_at);
    }

    public function test_generating_a_link_requires_a_responsible_department(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['responsible_department_id' => null]);

        $this->actingAs($inspector)
            ->post(route('cods.department-link.store', $cod))
            ->assertSessionHasErrors('department_id');

        $this->assertDatabaseCount('cod_department_links', 0);
    }

    public function test_issuing_a_new_link_revokes_the_previous_one(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = $this->assignedCod();

        $this->actingAs($inspector)->post(route('cods.department-link.store', $cod));
        $first = CodDepartmentLink::query()->sole();

        $this->actingAs($inspector)->post(route('cods.department-link.store', $cod));

        $this->assertNotNull($first->fresh()->revoked_at);
        $this->assertSame(1, CodDepartmentLink::query()->whereNull('revoked_at')->count());
    }

    public function test_an_inspector_can_revoke_the_active_link(): void
    {
        $inspector = User::factory()->inspector()->create();
        $cod = $this->assignedCod();
        [$link, $token] = $this->makeLink($cod);

        $this->actingAs($inspector)
            ->post(route('cods.department-link.revoke', $cod))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($link->fresh()->revoked_at);
        $this->get(route('department-link.show', $token))->assertNotFound();
    }
}
