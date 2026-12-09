<?php

namespace Tests\Feature\Cod;

use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\Department;
use App\Models\Site;
use App\Models\User;
use App\Services\CodNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateCodTest extends TestCase
{
    use CodTestHelpers, RefreshDatabase;

    public function test_authenticated_user_creates_a_cod_with_number_status_and_history(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('cods.store'), $this->validPayload());

        $cod = Cod::query()->sole();
        $response->assertRedirect(route('cods.show', $cod));

        $this->assertSame(sprintf('COD-%d-0001', now()->year), $cod->number);
        $this->assertSame($user->getKey(), $cod->initiator_id);
        $this->assertFalse($cod->is_anonymous);
        $this->assertSame('Jean Observateur', $cod->observer_name);
        $this->assertSame(CodStatus::CODE_LANCE, $cod->status->code);

        $history = $cod->statusHistory()->sole();
        $this->assertNull($history->from_status_id);
        $this->assertSame($cod->status_id, $history->to_status_id);
        $this->assertSame($user->getKey(), $history->actor_user_id);

        $this->assertSame(1, AuditLog::query()->where('action', 'cod.created')->count());
    }

    public function test_numbers_are_sequential_and_follow_the_admin_pattern(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('cods.store'), $this->validPayload());
        $this->actingAs($user)->post(route('cods.store'), $this->validPayload());

        AppSetting::query()->where('key', AppSetting::KEY_COD_NUMBER_PATTERN)->update(['value' => 'HSE/{YYYY}/{SEQ:6}']);

        $this->actingAs($user)->post(route('cods.store'), $this->validPayload());

        $year = now()->year;
        $this->assertSame(
            ["COD-{$year}-0001", "COD-{$year}-0002", "HSE/{$year}/000003"],
            Cod::query()->orderBy('number_seq')->pluck('number')->all()
        );
    }

    public function test_sequence_restarts_for_another_year(): void
    {
        Cod::factory()->create()->forceFill(['number_year' => now()->year, 'number_seq' => 41])->save();

        $generator = app(CodNumberGenerator::class);

        $this->assertSame(42, $generator->next((int) now()->year)['seq']);
        $this->assertSame(1, $generator->next((int) now()->year + 1)['seq']);
    }

    public function test_required_fields_are_enforced(): void
    {
        $response = $this->actingAs(User::factory()->create())->post(route('cods.store'), []);

        $response->assertSessionHasErrors([
            'cod_type_id', 'site_id', 'location_id', 'observed_date', 'observed_time',
            'observation', 'hse_informed', 'observer_name', 'observer_department_id',
        ]);
        $this->assertSame(0, Cod::query()->count());
    }

    public function test_narrative_fields_are_limited_to_300_characters(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('cods.store'), $this->validPayload([
                'observation' => str_repeat('a', 301),
                'immediate_corrective_actions' => str_repeat('b', 301),
                'improvement_proposal' => str_repeat('c', 301),
            ]))
            ->assertSessionHasErrors(['observation', 'immediate_corrective_actions', 'improvement_proposal']);

        // 300 visible characters with browser CRLF line breaks are accepted.
        $text = str_repeat('a', 149)."\r\n".str_repeat('b', 150);

        $this->actingAs($user)
            ->post(route('cods.store'), $this->validPayload(['observation' => $text]))
            ->assertSessionHasNoErrors();

        $this->assertSame(300, mb_strlen(Cod::query()->sole()->observation));
    }

    public function test_location_must_belong_to_the_selected_site(): void
    {
        $hmd = Site::query()->where('code', 'HMD')->firstOrFail();

        $this->actingAs(User::factory()->create())
            ->post(route('cods.store'), $this->validPayload(['site_id' => $hmd->getKey()]))
            ->assertSessionHasErrors('location_id');
    }

    public function test_other_site_requires_free_text_location(): void
    {
        $user = User::factory()->create();
        $other = Site::query()->where('code', Site::CODE_OTHER)->firstOrFail();

        $this->actingAs($user)
            ->post(route('cods.store'), $this->validPayload(['site_id' => $other->getKey(), 'location_id' => null]))
            ->assertSessionHasErrors('location_free_text');

        $this->actingAs($user)
            ->post(route('cods.store'), $this->validPayload([
                'site_id' => $other->getKey(),
                'location_id' => null,
                'location_free_text' => 'Route nationale 3',
            ]))
            ->assertSessionHasNoErrors();

        $cod = Cod::query()->sole();
        $this->assertNull($cod->location_id);
        $this->assertSame('Route nationale 3', $cod->location_free_text);
    }

    public function test_form_defaults_to_today_and_prefills_the_observer_from_the_account(): void
    {
        $department = Department::query()->where('code', 'ITC')->firstOrFail();
        $user = User::factory()->create([
            'display_name' => 'Amina Test',
            'department_id' => $department->getKey(),
            'service' => 'Réseaux',
        ]);

        $response = $this->actingAs($user)->get(route('cods.create'));

        $response->assertOk();
        $defaults = $response->viewData('defaults');
        $this->assertSame(now('Africa/Algiers')->toDateString(), $defaults['observed_date']);
        $this->assertSame('Amina Test', $defaults['observer_name']);
        $this->assertSame($department->getKey(), $defaults['observer_department_id']);
        $this->assertSame('Réseaux', $defaults['observer_service']);
        $this->assertFalse($response->viewData('isAnonymous'));
    }
}
