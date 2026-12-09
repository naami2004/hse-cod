<?php

namespace Tests\Feature\Qa;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Cod\CodTestHelpers;
use Tests\TestCase;

/**
 * QA hardening: the mandatory edge cases of the team-qa playbook that the
 * build suite did not cover yet (throttling, blocked accounts, locale/theme
 * validation, unknown identifiers, oversized search input).
 *
 * Spec v2.2: §4.5 (session security), §8.7 (anonymous limits), §10.2 (locale
 * and theme), plus the generic robustness rule "no 500 on bad input".
 */
class HardeningTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    public function test_login_is_throttled_after_five_failures_on_the_same_account(): void
    {
        $admin = User::factory()->localAdmin()->create(['username' => 'local-admin']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->from(route('login'))
                ->post(route('login.store'), ['username' => $admin->username, 'password' => 'wrong-password'])
                ->assertRedirect(route('login'))
                ->assertSessionHasErrors('username');
        }

        $this->from(route('login'))
            ->post(route('login.store'), ['username' => $admin->username, 'password' => 'wrong-password'])
            ->assertStatus(429);

        $this->assertGuest();
    }

    public function test_a_blocked_local_administrator_cannot_sign_in(): void
    {
        $admin = User::factory()->localAdmin()->inactive()->create(['username' => 'blocked-admin']);

        $this->from(route('login'))
            ->post(route('login.store'), ['username' => $admin->username, 'password' => 'password'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_the_locale_switch_is_persisted_and_renders_right_to_left(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'fr']);

        $this->actingAs($admin)
            ->post(route('locale.switch'), ['locale' => 'ar'])
            ->assertRedirect();

        $this->assertSame('ar', $admin->fresh()->locale);

        $this->actingAs($admin->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('bootstrap.rtl.min.css', false);
    }

    public function test_an_unsupported_locale_is_rejected(): void
    {
        $admin = User::factory()->admin()->create(['locale' => 'fr']);

        $this->actingAs($admin)
            ->from(route('home'))
            ->post(route('locale.switch'), ['locale' => 'de'])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('locale');

        $this->assertSame('fr', $admin->fresh()->locale);
    }

    public function test_an_unsupported_theme_is_rejected(): void
    {
        $admin = User::factory()->admin()->create(['theme' => 'modern']);

        $this->actingAs($admin)
            ->from(route('home'))
            ->post(route('theme.switch'), ['theme' => 'neon'])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('theme');

        $this->assertSame('modern', $admin->fresh()->theme);
    }

    public function test_a_user_can_switch_to_the_mint_theme(): void
    {
        $admin = User::factory()->admin()->create(['theme' => 'modern']);

        $this->actingAs($admin)
            ->from(route('home'))
            ->post(route('theme.switch'), ['theme' => 'mint'])
            ->assertRedirect(route('home'));

        $this->assertSame('mint', $admin->fresh()->theme);

        $this->actingAs($admin->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme="mint"', false);
    }

    public function test_mint_is_a_valid_default_theme_setting(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'cod_number_pattern' => 'COD-{YYYY}-{SEQ:4}',
                'default_theme' => 'mint',
                'department_link_ttl_days' => 28,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('mint', AppSetting::getValue(AppSetting::KEY_DEFAULT_THEME));
    }

    public function test_a_user_can_switch_to_the_dashdark_theme(): void
    {
        $admin = User::factory()->admin()->create(['theme' => 'modern']);

        $this->actingAs($admin)
            ->from(route('home'))
            ->post(route('theme.switch'), ['theme' => 'dashdark'])
            ->assertRedirect(route('home'));

        $this->assertSame('dashdark', $admin->fresh()->theme);

        $this->actingAs($admin->fresh())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('data-theme="dashdark"', false);
    }

    public function test_dashdark_is_a_valid_default_theme_setting(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'cod_number_pattern' => 'COD-{YYYY}-{SEQ:4}',
                'default_theme' => 'dashdark',
                'department_link_ttl_days' => 28,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('dashdark', AppSetting::getValue(AppSetting::KEY_DEFAULT_THEME));
    }

    public function test_an_unknown_numeric_identifier_returns_404_not_500(): void
    {
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)->get('/cods/999999')->assertNotFound();
        $this->actingAs($inspector)->get('/cods/999999/export/pdf')->assertNotFound();
        $this->actingAs($inspector)->get('/cods/999999/export/docx')->assertNotFound();
    }

    public function test_the_excel_export_of_an_unknown_number_is_valid_but_empty(): void
    {
        $inspector = User::factory()->inspector()->create();

        $response = $this->actingAs($inspector)->get(route('cods.export.xlsx', ['number' => 'COD-9999-9999']));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $response->streamedContent());
        $this->assertSame(1, AuditLog::query()->where('action', 'cod.exported.xlsx')->count());
    }

    public function test_unknown_reference_identifiers_are_rejected_without_creating_a_cod(): void
    {
        $user = User::factory()->create();
        $before = Cod::query()->count();

        $this->actingAs($user)
            ->from(route('cods.create'))
            ->post(route('cods.store'), $this->validPayload([
                'cod_type_id' => CodType::query()->max('id') + 999,
            ]))
            ->assertRedirect(route('cods.create'))
            ->assertSessionHasErrors('cod_type_id');

        $this->assertSame($before, Cod::query()->count());
    }

    public function test_an_oversized_search_query_is_handled_without_error(): void
    {
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)
            ->getJson(route('cods.search', ['q' => str_repeat('a', 500)]))
            ->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_the_anonymous_form_cannot_be_used_to_create_an_identified_cod(): void
    {
        $admin = User::factory()->admin()->create();
        $before = Cod::query()->where('is_anonymous', true)->count();

        $this->post(route('cods.store'), $this->anonymousPayload(['is_anonymous' => '0']))->assertRedirect();

        $this->assertSame($before + 1, Cod::query()->where('is_anonymous', true)->count());
        $this->assertSame(0, Cod::query()->where('initiator_id', $admin->getKey())->count());
    }
}
