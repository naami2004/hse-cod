<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\Laureate;
use App\Models\LaureatePeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Manual laureate election (spec §7.3, §8.6, architecture §10).
 */
class LaureateElectionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function period(array $attributes = []): LaureatePeriod
    {
        return LaureatePeriod::query()->create(array_merge([
            'year' => 2026,
            'label' => 'Période de test',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'is_closed' => false,
            'created_by_user_id' => $this->admin()->getKey(),
        ], $attributes));
    }

    private function closedCod(string $closedAt, array $attributes = []): Cod
    {
        // Observed on the closure day by default, so fixtures satisfy both
        // the old closed-date rule and the current observed-date rule.
        return Cod::factory()
            ->status(CodStatus::CODE_CLOTUREE)
            ->create(array_merge([
                'closed_at' => $closedAt,
                'observed_date' => substr($closedAt, 0, 10),
            ], $attributes));
    }

    public function test_an_admin_creates_a_period_and_it_is_audited(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.laureates.periods.store'), [
            'year' => 2026,
            'label' => 'Premier semestre',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
        ]);

        $response->assertRedirect();

        $period = LaureatePeriod::query()->sole();

        $this->assertSame(2026, $period->year);
        $this->assertFalse($period->is_closed);
        $this->assertSame($admin->getKey(), $period->created_by_user_id);
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.laureates.period.created')->count());
    }

    public function test_a_period_rejects_an_end_date_before_the_start(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.laureates.periods.store'), [
                'year' => 2026,
                'start_date' => '2026-06-30',
                'end_date' => '2026-01-01',
            ])
            ->assertSessionHasErrors('end_date');

        $this->assertSame(0, LaureatePeriod::query()->count());
    }

    public function test_only_cods_closed_inside_the_period_are_eligible(): void
    {
        $admin = $this->admin();
        $period = $this->period();

        // Eligibility now keys on observed_date (inside the period), the
        // COD must be non-anonymous and not cancelled.
        $inside = $this->closedCod('2026-03-15 09:00:00');
        $this->closedCod('2025-11-30 09:00:00'); // observed before the period
        $this->closedCod('2026-08-01 09:00:00'); // observed after the period
        Cod::factory()->status(CodStatus::CODE_EN_COURS)->create([
            'closed_at' => '2026-03-01 09:00:00',
            'observed_date' => '2026-07-15', // closed inside, observed outside
        ]);
        Cod::factory()->status(CodStatus::CODE_ANNULEE)->create([
            'closed_at' => '2026-03-01 09:00:00',
            'observed_date' => '2026-03-01',
        ]);
        Cod::factory()->anonymous()->status(CodStatus::CODE_CLOTUREE)->create([
            'closed_at' => '2026-03-01 09:00:00',
            'observed_date' => '2026-03-01',
        ]);

        $response = $this->actingAs($admin)
            ->getJson(route('admin.laureates.periods.eligible', $period))
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertSame([$inside->getKey()], $ids);
        $this->assertSame(1, $response->json('meta.total'));
    }

    public function test_every_non_cancelled_status_observed_inside_is_eligible_and_electable(): void
    {
        $admin = $this->admin();

        foreach ([CodStatus::CODE_LANCE, CodStatus::CODE_EN_COURS, CodStatus::CODE_AFFECTEE, CodStatus::CODE_CLOTUREE] as $code) {
            $period = $this->period(['label' => 'Période '.$code]);
            $cod = Cod::factory()->status($code)->create(['observed_date' => '2026-03-10']);

            $ids = collect(
                $this->actingAs($admin)
                    ->getJson(route('admin.laureates.periods.eligible', $period))
                    ->assertOk()
                    ->json('data')
            )->pluck('id')->all();

            $this->assertContains($cod->getKey(), $ids, $code.' should be eligible');

            $this->actingAs($admin)
                ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
                ->assertOk();
        }

        $this->assertSame(4, Laureate::query()->count());
    }

    public function test_a_cancelled_cod_cannot_be_elected(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $cancelled = Cod::factory()->status(CodStatus::CODE_ANNULEE)->create(['observed_date' => '2026-03-10']);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cancelled->getKey()])
            ->assertStatus(422)
            ->assertJsonPath('error.message', __('laureates.errors.ineligible'));

        $this->assertSame(0, Laureate::query()->count());
    }

    public function test_an_anonymous_cod_cannot_be_elected(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $anonymous = Cod::factory()->anonymous()->status(CodStatus::CODE_CLOTUREE)->create(['observed_date' => '2026-03-10']);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $anonymous->getKey()])
            ->assertStatus(422)
            ->assertJsonPath('error.message', __('laureates.errors.ineligible'));

        $this->assertSame(0, Laureate::query()->count());
    }

    public function test_a_cod_observed_outside_the_period_is_rejected_even_when_closed_inside(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create([
            'closed_at' => '2026-03-15 09:00:00',
            'observed_date' => '2026-07-15',
        ]);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertStatus(422)
            ->assertJsonPath('error.message', __('laureates.errors.ineligible'));

        $this->assertSame(0, Laureate::query()->count());
    }

    public function test_a_cod_closed_after_the_period_but_observed_inside_is_eligible(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $cod = Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create([
            'closed_at' => '2026-08-15 09:00:00',
            'observed_date' => '2026-03-10',
        ]);

        $ids = collect(
            $this->actingAs($admin)
                ->getJson(route('admin.laureates.periods.eligible', $period))
                ->assertOk()
                ->json('data')
        )->pluck('id')->all();

        $this->assertSame([$cod->getKey()], $ids);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertOk();

        $this->assertSame(1, Laureate::query()->count());
    }

    public function test_an_open_period_can_be_deleted_with_its_winners(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $cod = $this->closedCod('2026-03-01 09:00:00');

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertOk();

        $this->actingAs($admin)
            ->deleteJson(route('admin.laureates.periods.destroy', $period))
            ->assertOk();

        $this->assertSame(0, LaureatePeriod::query()->count());
        $this->assertSame(0, Laureate::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.laureates.period.deleted')->count());
    }

    public function test_a_closed_period_cannot_be_deleted(): void
    {
        $admin = $this->admin();
        $period = $this->period(['is_closed' => true, 'closed_at' => now()]);
        $cod = $this->closedCod('2026-03-01 09:00:00');
        Laureate::query()->create([
            'laureate_period_id' => $period->getKey(),
            'cod_id' => $cod->getKey(),
            'rank' => 1,
            'selected_by_user_id' => $admin->getKey(),
            'selected_at' => now(),
        ]);

        // PeriodClosedException renders 409 for JSON (LaureateElectionException).
        $this->actingAs($admin)
            ->deleteJson(route('admin.laureates.periods.destroy', $period))
            ->assertStatus(409)
            ->assertJsonPath('error.message', __('laureates.errors.period_closed'));

        $this->assertSame(1, LaureatePeriod::query()->count());
        $this->assertSame(1, Laureate::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'admin.laureates.period.deleted')->count());
    }

    public function test_a_non_admin_cannot_delete_a_period(): void
    {
        $period = $this->period();
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)
            ->deleteJson(route('admin.laureates.periods.destroy', $period))
            ->assertForbidden();

        $this->assertSame(1, LaureatePeriod::query()->count());
    }

    public function test_the_eligible_list_searches_on_the_number(): void
    {
        $admin = $this->admin();
        $period = $this->period();

        $wanted = $this->closedCod('2026-02-01 09:00:00');
        $this->closedCod('2026-02-02 09:00:00');

        $ids = collect(
            $this->actingAs($admin)
                ->getJson(route('admin.laureates.periods.eligible', ['period' => $period, 'q' => $wanted->number]))
                ->assertOk()
                ->json('data')
        )->pluck('id')->all();

        $this->assertSame([$wanted->getKey()], $ids);
    }

    public function test_an_ineligible_cod_cannot_be_elected(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $outside = $this->closedCod('2026-09-01 09:00:00');

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $outside->getKey()])
            ->assertStatus(422)
            ->assertJsonPath('error.message', __('laureates.errors.ineligible'));

        $this->assertSame(0, Laureate::query()->count());
    }

    public function test_a_period_holds_three_ranked_winners_at_most(): void
    {
        $admin = $this->admin();
        $period = $this->period();

        $cods = collect([
            $this->closedCod('2026-02-01 09:00:00'),
            $this->closedCod('2026-03-01 09:00:00'),
            $this->closedCod('2026-04-01 09:00:00'),
            $this->closedCod('2026-05-01 09:00:00'),
        ]);

        foreach ($cods->take(3) as $cod) {
            $this->actingAs($admin)
                ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
                ->assertOk();
        }

        $this->assertSame([1, 2, 3], $period->laureates()->pluck('rank')->map(fn ($r) => (int) $r)->all());

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cods->last()->getKey()])
            ->assertStatus(422)
            ->assertJsonPath('error.message', __('laureates.errors.limit'));

        $this->assertSame(3, Laureate::query()->count());
    }

    public function test_the_same_cod_cannot_be_elected_twice_in_a_period(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $cod = $this->closedCod('2026-03-01 09:00:00');

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertStatus(422)
            ->assertJsonPath('error.message', __('laureates.errors.duplicate'));

        $this->assertSame(1, Laureate::query()->count());
    }

    public function test_winners_can_be_reordered_and_removed(): void
    {
        $admin = $this->admin();
        $period = $this->period();

        $first = $this->closedCod('2026-02-01 09:00:00');
        $second = $this->closedCod('2026-03-01 09:00:00');

        foreach ([$first, $second] as $cod) {
            $this->actingAs($admin)
                ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
                ->assertOk();
        }

        $ids = $period->laureates()->orderBy('rank')->pluck('id')->map(fn ($id) => (int) $id)->all();

        // Swap the two ranks; the unique index must not get in the way.
        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.save', $period), ['winners' => array_reverse($ids)])
            ->assertOk();

        $this->assertSame(
            [$ids[1], $ids[0]],
            $period->laureates()->orderBy('rank')->pluck('id')->map(fn ($id) => (int) $id)->all(),
        );

        $this->actingAs($admin)
            ->deleteJson(route('admin.laureates.periods.winners.destroy', [$period, $ids[0]]))
            ->assertOk();

        $remaining = $period->laureates()->orderBy('rank')->get();

        $this->assertCount(1, $remaining);
        $this->assertSame(1, $remaining->first()->rank);
        $this->assertSame($ids[1], $remaining->first()->getKey());
    }

    public function test_a_closed_period_is_immutable_until_an_admin_reopens_it(): void
    {
        $admin = $this->admin();
        $period = $this->period(['is_closed' => true, 'closed_at' => now()]);
        $cod = $this->closedCod('2026-03-01 09:00:00');

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertStatus(409)
            ->assertJsonPath('error.message', __('laureates.errors.period_closed'));

        $this->assertSame(0, Laureate::query()->count());

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.reopen', $period))
            ->assertOk()
            ->assertJsonPath('data.is_closed', false);

        $this->assertFalse($period->fresh()->is_closed);
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.laureates.period.reopened')->count());

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertOk();

        $this->assertSame(1, Laureate::query()->count());
    }

    public function test_closing_a_period_is_audited(): void
    {
        $admin = $this->admin();
        $period = $this->period();

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.close', $period))
            ->assertOk()
            ->assertJsonPath('data.is_closed', true);

        $this->assertTrue($period->fresh()->is_closed);
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.laureates.period.closed')->count());
    }

    public function test_the_period_export_is_an_xlsx_file(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $this->closedCod('2026-03-01 09:00:00');

        $response = $this->actingAs($admin)->get(route('admin.laureates.periods.export', $period));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.laureates.exported')->count());
    }

    public function test_the_admin_and_public_pages_render(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $cod = $this->closedCod('2026-03-01 09:00:00');

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertOk();

        $this->actingAs($admin)->get(route('admin.laureates.index'))->assertOk();
        $this->actingAs($admin)
            ->get(route('admin.laureates.index', ['period' => $period->getKey()]))
            ->assertOk()
            ->assertSee($cod->number);

        $this->actingAs(User::factory()->inspector()->create())
            ->get(route('laureates.index'))
            ->assertOk()
            ->assertSee($cod->number);
    }

    public function test_the_public_page_shows_the_winners_as_frames(): void
    {
        $admin = $this->admin();
        $period = $this->period();

        $names = ['Alice Première', 'Bob Deuxième', 'Carol Troisième'];
        $cods = [];
        foreach ($names as $i => $name) {
            $cod = Cod::factory()
                ->status(CodStatus::CODE_CLOTUREE)
                ->create([
                    'closed_at' => '2026-0'.($i + 2).'-15 09:00:00',
                    'observed_date' => '2026-0'.($i + 2).'-15',
                    'observer_name' => $name,
                ]);
            $cods[] = $cod;

            $this->actingAs($admin)
                ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
                ->assertOk();
        }

        $response = $this->actingAs(User::factory()->inspector()->create())
            ->get(route('laureates.index'))
            ->assertOk();

        // Winner names are shown under their frames, with the COD context kept.
        foreach ($names as $name) {
            $response->assertSee($name);
        }
        foreach ($cods as $cod) {
            $response->assertSee($cod->number);
        }

        // The three rank frames and their localized place labels are present.
        foreach (range(1, 3) as $rank) {
            $response->assertSee('images/laureates/rank-'.$rank.'.webp', false);
            $response->assertSee(__('laureates.public.place_'.$rank));
        }
        $response->assertSee('laureate-frame', false);
        $response->assertSee('laureates-filter', false);
        $response->assertDontSee('<table', false);
    }

    public function test_the_public_page_shows_unattributed_slots_for_missing_ranks(): void
    {
        $admin = $this->admin();
        $period = $this->period();
        $cod = Cod::factory()
            ->status(CodStatus::CODE_CLOTUREE)
            ->create(['closed_at' => '2026-03-15 09:00:00', 'observed_date' => '2026-03-15', 'observer_name' => 'Solo Gagnant']);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $period), ['cod_id' => $cod->getKey()])
            ->assertOk();

        $this->actingAs(User::factory()->inspector()->create())
            ->get(route('laureates.index'))
            ->assertOk()
            ->assertSee('Solo Gagnant')
            ->assertSee(__('laureates.public.place_2'))
            ->assertSee(__('laureates.public.place_3'))
            ->assertSee(__('laureates.public.not_attributed'));
    }

    public function test_the_public_page_lists_the_latest_period_by_date_first(): void
    {
        $admin = $this->admin();

        // Discriminating periods: by DATE the Oct-Dec period is the latest,
        // even though its year label (2026) is smaller than the Jul-Sep
        // period's label (2027). Latest-by-date must win over the year label.
        $this->period([
            'year' => 2027,
            'label' => 'YearLabel2027-JulSep2026',
            'start_date' => '2026-07-01',
            'end_date' => '2026-09-30',
        ]);
        $latest = $this->period([
            'year' => 2026,
            'label' => 'LatestByDate-OctDec2026',
            'start_date' => '2026-10-01',
            'end_date' => '2026-12-31',
        ]);
        $this->period([
            'year' => 2025,
            'label' => 'Ancienne-JanJun2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
        ]);

        $cod = Cod::factory()
            ->status(CodStatus::CODE_CLOTUREE)
            ->create(['closed_at' => '2026-11-15 09:00:00', 'observed_date' => '2026-11-15', 'observer_name' => 'GagnantPlusRecent']);

        $this->actingAs($admin)
            ->postJson(route('admin.laureates.periods.winners.store', $latest), ['cod_id' => $cod->getKey()])
            ->assertOk();

        $response = $this->actingAs(User::factory()->inspector()->create())
            ->get(route('laureates.index'))
            ->assertOk();

        // All periods stay visible; only their order changes.
        $response->assertSee('YearLabel2027-JulSep2026')
            ->assertSee('LatestByDate-OctDec2026')
            ->assertSee('Ancienne-JanJun2026')
            ->assertSee('GagnantPlusRecent');

        // strpos order check (assertSeeInOrder not verified against the
        // vendored framework in this mirror): latest period first, and its
        // winner frame appears before the next period's label.
        $content = (string) $response->getContent();
        $latestPos = strpos($content, 'LatestByDate-OctDec2026');
        $winnerPos = strpos($content, 'GagnantPlusRecent');
        $yearLabelledPos = strpos($content, 'YearLabel2027-JulSep2026');
        $oldestPos = strpos($content, 'Ancienne-JanJun2026');

        $this->assertNotFalse($latestPos);
        $this->assertNotFalse($winnerPos);
        $this->assertNotFalse($yearLabelledPos);
        $this->assertNotFalse($oldestPos);
        $this->assertLessThan($yearLabelledPos, $latestPos);
        $this->assertLessThan($yearLabelledPos, $winnerPos);
        $this->assertLessThan($oldestPos, $yearLabelledPos);
    }

    public function test_the_public_page_orders_periods_by_end_date_latest_first(): void
    {
        // Discriminating periods: by end date the Dec06-Dec16 period is the
        // latest, even though its start (Dec 06) is earlier than Dec 07.
        // End-date-first must win over the start date.
        $this->period([
            'label' => 'EndsEarlier-Dec07Dec09',
            'start_date' => '2026-12-07',
            'end_date' => '2026-12-09',
        ]);
        $this->period([
            'label' => 'EndsLater-Dec06Dec16',
            'start_date' => '2026-12-06',
            'end_date' => '2026-12-16',
        ]);

        $response = $this->actingAs(User::factory()->inspector()->create())
            ->get(route('laureates.index'))
            ->assertOk();

        // All periods stay visible; only their order changes.
        $response->assertSee('EndsEarlier-Dec07Dec09')
            ->assertSee('EndsLater-Dec06Dec16');

        $content = (string) $response->getContent();
        $endsLaterPos = strpos($content, 'EndsLater-Dec06Dec16');
        $endsEarlierPos = strpos($content, 'EndsEarlier-Dec07Dec09');

        $this->assertNotFalse($endsLaterPos);
        $this->assertNotFalse($endsEarlierPos);
        $this->assertLessThan($endsEarlierPos, $endsLaterPos);
    }

    public function test_laureates_stay_admin_only(): void
    {
        $inspector = User::factory()->inspector()->create();

        $this->actingAs($inspector)
            ->get(route('admin.laureates.index'))
            ->assertForbidden();

        $this->actingAs($inspector)
            ->post(route('admin.laureates.periods.store'), [
                'year' => 2026,
                'start_date' => '2026-01-01',
                'end_date' => '2026-06-30',
            ])
            ->assertForbidden();
    }

    public function test_a_guest_is_redirected_to_the_login_page(): void
    {
        $this->get(route('laureates.index'))->assertRedirect(route('login'));
    }
}
