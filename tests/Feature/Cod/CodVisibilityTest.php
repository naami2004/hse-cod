<?php

namespace Tests\Feature\Cod;

use App\Models\Cod;
use App\Models\CodComment;
use App\Models\CodStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CodVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_only_finds_their_own_cods(): void
    {
        $user = User::factory()->create();
        $mine = Cod::factory()->create(['initiator_id' => $user->getKey()]);
        Cod::factory()->create();
        Cod::factory()->anonymous()->create();

        $response = $this->actingAs($user)->getJson(route('cods.search'));

        $response->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('error', null);
        $this->assertSame([$mine->number], array_column($response->json('data'), 'number'));
    }

    public function test_search_page_renders_for_every_role(): void
    {
        Cod::factory()->create();

        foreach ([User::factory()->create(), User::factory()->inspector()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)
                ->get(route('cods.index'))
                ->assertOk()
                ->assertSee(__('cod.list.number_label'))
                ->assertSee('JavaScript');
        }
    }

    public function test_inspector_and_admin_find_every_cod_including_anonymous(): void
    {
        Cod::factory()->count(2)->create();
        Cod::factory()->anonymous()->create();

        foreach ([User::factory()->inspector()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->getJson(route('cods.search'))->assertOk()->assertJsonPath('meta.total', 3);
        }
    }

    public function test_search_filters_by_number_status_site_and_text(): void
    {
        $inspector = User::factory()->inspector()->create();
        $closed = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->site('HMD')->create(['observation' => 'Câble dénudé au magasin']);
        Cod::factory()->create(['observation' => 'Fuite de gasoil']);

        $this->actingAs($inspector);

        $this->getJson(route('cods.search', ['number' => $closed->number]))
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $closed->getKey());
        $this->getJson(route('cods.search', ['status_id' => $closed->status_id]))->assertJsonPath('meta.total', 1);
        $this->getJson(route('cods.search', ['site_id' => $closed->site_id]))->assertJsonPath('meta.total', 1);
        $this->getJson(route('cods.search', ['q' => 'gasoil']))->assertJsonPath('meta.total', 1);
        $this->getJson(route('cods.search', ['q' => '100%_']))->assertJsonPath('meta.total', 0);
        $this->getJson(route('cods.search', ['status_id' => 'x', 'from' => 'not-a-date', 'sort' => 'drop table']))
            ->assertOk()->assertJsonPath('meta.total', 2);
    }

    public function test_detail_is_limited_to_the_owner_and_hse_roles(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);

        $this->actingAs($owner)->get(route('cods.show', $cod))->assertOk()->assertSee($cod->number);
        $this->actingAs(User::factory()->inspector()->create())->get(route('cods.show', $cod))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('cods.show', $cod))->assertForbidden();
    }

    public function test_internal_comments_are_hidden_from_the_owner(): void
    {
        $owner = User::factory()->create();
        $inspector = User::factory()->inspector()->create();
        $cod = Cod::factory()->create(['initiator_id' => $owner->getKey()]);
        CodComment::create(['cod_id' => $cod->getKey(), 'user_id' => $inspector->getKey(), 'body' => 'Note interne confidentielle']);

        $this->actingAs($owner)->get(route('cods.show', $cod))->assertOk()->assertDontSee('Note interne confidentielle');
        $this->actingAs($inspector)->get(route('cods.show', $cod))->assertOk()->assertSee('Note interne confidentielle');
    }

    public function test_hse_only_fields_are_hidden_from_the_owner(): void
    {
        $owner = User::factory()->create();
        $cod = Cod::factory()->create([
            'initiator_id' => $owner->getKey(),
            'preventive_curative_actions' => 'Remplacer le flexible HP',
        ]);

        $this->actingAs($owner)->get(route('cods.show', $cod))
            ->assertOk()
            ->assertDontSee(__('cod.show.section_hse'))
            ->assertDontSee('Remplacer le flexible HP');

        $this->actingAs(User::factory()->inspector()->create())->get(route('cods.show', $cod))
            ->assertOk()
            ->assertSee(__('cod.show.section_hse'))
            ->assertSee('Remplacer le flexible HP');
    }

    public function test_non_numeric_identifiers_return_404_never_500(): void
    {
        $this->actingAs(User::factory()->inspector()->create());

        $this->get('/cods/abc')->assertNotFound();
        $this->get('/cods/1%27%20OR%201=1')->assertNotFound();
        $this->get('/cods/999999')->assertNotFound();
        $this->get('/cods/1/attachments/xyz')->assertNotFound();
    }

    public function test_blocked_user_loses_access(): void
    {
        $user = User::factory()->inactive()->create();

        $this->actingAs($user)->get(route('cods.index'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_excel_export_is_reserved_to_inspector_and_admin(): void
    {
        Cod::factory()->create(['observation' => '=HYPERLINK("http://x","y")']);

        $this->actingAs(User::factory()->create())->get(route('cods.export.xlsx'))->assertForbidden();

        foreach ([User::factory()->inspector()->create(), User::factory()->admin()->create()] as $user) {
            $response = $this->actingAs($user)->get(route('cods.export.xlsx'));

            $response->assertOk();
            $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
            $this->assertMatchesRegularExpression('/cod-liste-\d{8}-\d{4}\.xlsx/', (string) $response->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('PK', $response->streamedContent());
        }
    }
}
