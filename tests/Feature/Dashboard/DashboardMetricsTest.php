<?php

namespace Tests\Feature\Dashboard;

use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\Department;
use App\Models\User;
use App\Services\CodSearchService;
use App\Services\DashboardMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    private function metrics(array $input = []): array
    {
        $service = app(DashboardMetrics::class);

        return $service->metrics($service->normalizeFilters($input + ['year' => 2026]));
    }

    private function seedCods(): void
    {
        $at = Carbon::create(2026, 3, 10, 12);

        // TFT: 4 created, 1 closed, 1 cancelled => 50 %.
        Cod::factory()->site('TFT')->count(2)->create(['created_at' => $at]);
        Cod::factory()->site('TFT')->status(CodStatus::CODE_CLOTUREE)->create(['created_at' => $at]);
        Cod::factory()->site('TFT')->status(CodStatus::CODE_ANNULEE)->create(['created_at' => $at]);

        // HMD: 1 created in March (open), 1 closed in September.
        Cod::factory()->site('HMD')->create(['created_at' => $at]);
        Cod::factory()->site('HMD')->status(CodStatus::CODE_CLOTUREE)->create(['created_at' => Carbon::create(2026, 9, 2, 12)]);

        // Another year is never counted.
        Cod::factory()->site('TFT')->status(CodStatus::CODE_CLOTUREE)->create(['created_at' => Carbon::create(2025, 3, 10, 12)]);
    }

    public function test_empty_period_reports_no_data_instead_of_zero_percent(): void
    {
        $data = $this->metrics();

        foreach (['global', 'tft', 'hmd', 'custom'] as $card) {
            $this->assertSame(0, $data['cards'][$card]['created']);
            $this->assertNull($data['cards'][$card]['advancement']);
        }

        $this->assertSame(0, $data['monthly']['total']);
    }

    public function test_global_tft_and_hmd_advancement_for_the_year(): void
    {
        $this->seedCods();

        $cards = $this->metrics()['cards'];

        $this->assertSame(6, $cards['global']['created']);
        $this->assertSame(50.0, $cards['global']['advancement']);
        $this->assertSame(4, $cards['tft']['created']);
        $this->assertSame(50.0, $cards['tft']['advancement']);
        $this->assertSame(2, $cards['hmd']['created']);
        $this->assertSame(50.0, $cards['hmd']['advancement']);
    }

    public function test_period_filters_restrict_the_date_range(): void
    {
        $this->seedCods();

        $first = $this->metrics(['period' => 'semester', 'semester' => 1])['cards'];
        $this->assertSame(5, $first['global']['created']);
        $this->assertSame(40.0, $first['global']['advancement']);
        $this->assertSame(0.0, $first['hmd']['advancement']);

        $september = $this->metrics(['period' => 'month', 'month' => 9])['cards'];
        $this->assertSame(1, $september['global']['created']);
        $this->assertSame(100.0, $september['hmd']['advancement']);
        $this->assertNull($september['tft']['advancement']);

        $custom = $this->metrics(['period' => 'custom', 'from' => '2026-09-01', 'to' => '2026-09-30'])['cards'];
        $this->assertSame(1, $custom['global']['created']);
    }

    public function test_auto_filtered_cards_ignore_site_and_department_but_custom_follows_them(): void
    {
        $this->seedCods();
        $hmdSite = Cod::factory()->site('HMD')->make()->site_id;
        $department = Department::query()->where('code', 'MN')->firstOrFail();
        Cod::query()->where('site_id', $hmdSite)->update(['responsible_department_id' => $department->getKey()]);

        $data = $this->metrics(['site_id' => $hmdSite, 'department_id' => $department->getKey(), 'group' => 'department']);

        $this->assertSame(6, $data['cards']['global']['created']);
        $this->assertSame(4, $data['cards']['tft']['created']);
        $this->assertSame(2, $data['cards']['custom']['created']);
        $this->assertSame(50.0, $data['cards']['custom']['advancement']);

        $rows = collect($data['breakdown'])->where('created', '>', 0)->values();
        $this->assertCount(1, $rows);
        $this->assertSame('MN', $rows[0]['label']);
    }

    public function test_breakdown_by_department_has_an_unassigned_row(): void
    {
        $this->seedCods();

        $unassigned = collect($this->metrics(['group' => 'department'])['breakdown'])->firstWhere('unassigned', true);

        $this->assertSame(6, $unassigned['created']);
    }

    public function test_invalid_filters_fall_back_to_safe_defaults(): void
    {
        $filters = app(DashboardMetrics::class)->normalizeFilters([
            'year' => 'abc', 'period' => 'weekly', 'month' => '99', 'site_id' => "1' OR 1=1", 'group' => 'x',
            'from' => '2026-13-45', 'to' => 'nope',
        ]);

        $this->assertSame((int) now()->year, $filters['year']);
        $this->assertSame('annual', $filters['period']);
        $this->assertSame(12, $filters['month']);
        $this->assertNull($filters['site_id']);
        $this->assertSame('site', $filters['group']);
    }

    public function test_home_page_and_json_endpoint_render_for_every_role(): void
    {
        $this->seedCods();

        foreach ([User::factory()->create(), User::factory()->inspector()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get(route('home', ['year' => 2026]))->assertOk();
        }

        $this->getJson(route('dashboard.metrics', ['year' => 2026]))
            ->assertOk()
            ->assertJsonPath('data.cards.global.created', 6)
            ->assertJsonPath('error', null);
    }

    /**
     * Dashboard ranges filter on created_at while COD search from/to filters
     * on observed_date, so pin both columns to the same mid-year date.
     */
    private function seedDashboardStatusCods(): int
    {
        $at = Carbon::create((int) now()->year, 6, 15, 12);
        $dates = ['created_at' => $at, 'observed_date' => $at->toDateString()];

        Cod::factory()->status(CodStatus::CODE_LANCE)->count(2)->create($dates);
        Cod::factory()->status(CodStatus::CODE_CLOTUREE)->create($dates);

        return (int) CodStatus::query()->where('code', CodStatus::CODE_LANCE)->value('id');
    }

    public function test_by_status_entries_carry_the_status_id(): void
    {
        $service = app(DashboardMetrics::class);
        $data = $service->metrics($service->normalizeFilters([]));

        $entry = collect($data['by_status'])->firstWhere('code', CodStatus::CODE_LANCE);
        $lance = CodStatus::query()->where('code', CodStatus::CODE_LANCE)->firstOrFail();

        $this->assertNotNull($entry);
        $this->assertSame($lance->getKey(), $entry['id']);

        foreach (['id', 'code', 'label', 'color', 'total'] as $key) {
            $this->assertArrayHasKey($key, $entry);
        }
    }

    public function test_home_page_links_each_status_to_filtered_cod_search(): void
    {
        $lanceStatusId = $this->seedDashboardStatusCods();

        $this->actingAs(User::factory()->inspector()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('cods?status_id='.$lanceStatusId, false);
    }

    public function test_dashboard_status_total_matches_cod_search_for_an_inspector(): void
    {
        $lanceStatusId = $this->seedDashboardStatusCods();
        $inspector = User::factory()->inspector()->create();

        $data = $this->metrics(['year' => (int) now()->year]);
        $lance = collect($data['by_status'])->firstWhere('code', CodStatus::CODE_LANCE);

        $this->assertNotNull($lance);
        $this->assertSame(2, $lance['total']);

        $search = app(CodSearchService::class);
        $count = $search->query($search->normalizeFilters([
            'status_id' => $lanceStatusId,
            'from' => $data['range']['from'],
            'to' => $data['range']['to'],
        ]), $inspector)->count();

        $this->assertSame($lance['total'], $count);
    }
}
