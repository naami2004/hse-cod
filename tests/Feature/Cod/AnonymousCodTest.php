<?php

namespace Tests\Feature\Cod;

use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnonymousCodTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    public function test_guest_sees_the_anonymous_form_with_a_captcha(): void
    {
        $response = $this->get(route('cods.create'));

        $response->assertOk();
        $this->assertTrue($response->viewData('isAnonymous'));
        $this->assertNotEmpty($response->viewData('captchaQuestion'));
        $this->assertNull($response->viewData('defaults')['observer_name']);
    }

    public function test_guest_selected_locale_applies_to_the_anonymous_form(): void
    {
        // The locale switcher stores the choice in the session (first source
        // resolved by SetLocale); the anonymous form must honour it like the
        // login page does instead of falling back to the French default.
        $this->withSession(['locale' => 'ar'])
            ->get(route('cods.create'))
            ->assertOk()
            ->assertSee('lang="ar"', false)
            ->assertSee('dir="rtl"', false)
            ->assertSee(__('cod.anonymous_new', [], 'ar'));
    }

    public function test_guest_creates_an_anonymous_cod_without_any_identity(): void
    {
        $response = $this->post(route('cods.store'), $this->anonymousPayload());

        $response->assertRedirect(route('cods.submitted'));

        $cod = Cod::query()->sole();
        $this->assertTrue($cod->is_anonymous);
        $this->assertNull($cod->initiator_id);
        $this->assertNull($cod->observer_name);
        $this->assertNull($cod->observer_department_id);
        $this->assertNull($cod->observer_service);
        $this->assertNull($cod->statusHistory()->sole()->actor_user_id);

        $audit = AuditLog::query()->where('action', 'cod.created')->sole();
        $this->assertNull($audit->actor_user_id);
        $this->assertNull($audit->ip_address);

        $this->get(route('cods.submitted'))->assertOk()->assertSee($cod->number);
    }

    public function test_signed_in_user_can_report_anonymously(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('cods.store'), $this->anonymousPayload(['anonymous' => '1']))
            ->assertRedirect(route('cods.submitted'));

        $cod = Cod::query()->sole();
        $this->assertTrue($cod->is_anonymous);
        $this->assertNull($cod->initiator_id);
        $this->assertNull($cod->observer_name);
    }

    public function test_wrong_or_missing_captcha_is_rejected(): void
    {
        $this->post(route('cods.store'), $this->anonymousPayload(['captcha' => '8']))
            ->assertSessionHasErrors('captcha');

        $this->post(route('cods.store'), $this->anonymousPayload(['captcha' => '']))
            ->assertSessionHasErrors('captcha');

        $this->assertSame(0, Cod::query()->count());
    }

    public function test_a_captcha_answer_cannot_be_replayed(): void
    {
        $payload = $this->anonymousPayload();

        $this->post(route('cods.store'), $payload)->assertRedirect(route('cods.submitted'));
        $this->post(route('cods.store'), $payload)->assertSessionHasErrors('captcha');

        $this->assertSame(1, Cod::query()->count());
    }

    public function test_filled_honeypot_is_rejected(): void
    {
        $this->post(route('cods.store'), $this->anonymousPayload(['website' => 'http://spam.example']))
            ->assertSessionHasErrors('website');

        $this->assertSame(0, Cod::query()->count());
    }

    public function test_anonymous_submissions_are_limited_per_ip(): void
    {
        // The test client does not replay the session cookie, so the
        // 6-per-session limit cannot be reached here: this covers the
        // 20-per-10-minutes ceiling keyed on the IP (spec §8.7).
        for ($i = 0; $i < 20; $i++) {
            $this->post(route('cods.store'), $this->anonymousPayload())->assertRedirect(route('cods.submitted'));
        }

        $this->post(route('cods.store'), $this->anonymousPayload())->assertStatus(429);

        $this->assertSame(20, Cod::query()->count());
    }

    public function test_guest_cannot_browse_view_or_export_cods(): void
    {
        $cod = Cod::factory()->anonymous()->create();

        $this->get(route('cods.index'))->assertRedirect(route('login'));
        $this->get(route('cods.search'))->assertRedirect(route('login'));
        $this->get(route('cods.show', $cod))->assertRedirect(route('login'));
        $this->get(route('cods.export.xlsx'))->assertRedirect(route('login'));
        $this->get(route('home'))->assertRedirect(route('login'));
    }
}
