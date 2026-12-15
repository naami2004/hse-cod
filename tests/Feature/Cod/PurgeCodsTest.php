<?php

namespace Tests\Feature\Cod;

use App\Models\AppSetting;
use App\Models\Cod;
use App\Models\CodAttachment;
use App\Models\CodComment;
use App\Models\CodDepartmentLink;
use App\Models\CodSignature;
use App\Models\CodStatus;
use App\Models\CodStatusHistory;
use App\Models\Department;
use App\Models\Laureate;
use App\Models\LaureatePeriod;
use App\Models\Site;
use App\Models\User;
use App\Services\CodNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `cods:purge` removes every COD whatever its status, keeps the reference data
 * and resets the COD numbering counter.
 */
class PurgeCodsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
    }

    private function codWithChildren(string $label = 'a'): Cod
    {
        $cod = Cod::factory()->create();

        $path = 'cods/'.$cod->getKey().'/photo-'.$label.'.jpg';

        CodAttachment::create([
            'cod_id' => $cod->getKey(),
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'photo-'.$label.'.jpg',
            'stored_name' => 'photo-'.$label.'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'sort_order' => 0,
        ]);

        // The row alone is not enough: the purge must also remove the stored
        // photo and its folder, so the file has to exist on the disk.
        Storage::disk('private')->put($path, 'binary-'.random_int(1000, 9999));

        CodComment::create([
            'cod_id' => $cod->getKey(),
            'user_id' => User::factory()->admin()->create()->getKey(),
            'body' => 'Commentaire '.$label,
        ]);

        CodStatusHistory::create([
            'cod_id' => $cod->getKey(),
            'from_status_id' => null,
            'to_status_id' => CodStatus::query()->where('code', CodStatus::CODE_LANCE)->value('id'),
        ]);

        CodSignature::create([
            'cod_id' => $cod->getKey(),
            'signed_by_user_id' => User::factory()->inspector()->create()->getKey(),
            'signer_name' => 'Signataire',
            'signed_at' => now(),
            'integrity_hash' => str_repeat('a', 64),
            'payload_snapshot' => ['number' => $cod->number],
        ]);

        CodDepartmentLink::create([
            'cod_id' => $cod->getKey(),
            'department_id' => Department::query()->value('id'),
            'token_hash' => Str::random(64),
            'expires_at' => now()->addDays(7),
            'created_by_user_id' => User::factory()->admin()->create()->getKey(),
        ]);

        return $cod;
    }

    public function test_the_command_deletes_every_cod_with_its_children(): void
    {
        fwrite(STDERR, 'START cods='.Cod::query()->count()
            .' files='.implode(',', Storage::disk('private')->allFiles()).PHP_EOL);

        $cod = $this->codWithChildren();
        $this->codWithChildren('b');

        fwrite(STDERR, 'PRE cods='.Cod::query()->count()
            .' ids='.implode(',', Cod::query()->pluck('id')->all())
            .' paths='.implode(',', CodAttachment::query()->pluck('path')->all())
            .' files='.implode(',', Storage::disk('private')->allFiles()).PHP_EOL);

        $this->artisan('cods:purge --yes')->assertSuccessful();

        $this->assertSame(0, Cod::query()->count());
        $this->assertSame(0, CodAttachment::query()->count());
        $this->assertSame(0, CodComment::query()->count());
        $this->assertSame(0, CodStatusHistory::query()->count());
        $this->assertSame(0, CodSignature::query()->count());
        $this->assertSame(0, CodDepartmentLink::query()->count());

        // The photo file and its folder are gone from the private disk.
        $this->assertSame([], Storage::disk('private')->allFiles(), 'leftover: '.implode(',', Storage::disk('private')->allFiles()));
        $this->assertFalse(Storage::disk('private')->exists('cods/'.$cod->getKey()));
    }

    public function test_the_command_keeps_reference_data(): void
    {
        $cod = $this->codWithChildren();

        $statuses = CodStatus::query()->count();
        $sites = Site::query()->count();
        $departments = Department::query()->count();
        $users = User::query()->count();

        $this->artisan('cods:purge --yes')->assertSuccessful();

        $this->assertSame(0, Cod::query()->count());
        $this->assertSame($statuses, CodStatus::query()->count());
        $this->assertSame($sites, Site::query()->count());
        $this->assertSame($departments, Department::query()->count());
        $this->assertSame($users, User::query()->count());
        $this->assertNull($cod->fresh());
    }

    public function test_the_command_deletes_laureates_and_periods(): void
    {
        $cod = $this->codWithChildren();
        $admin = User::factory()->admin()->create();
        $period = LaureatePeriod::query()->create([
            'year' => 2026,
            'label' => 'Periode de test',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'is_closed' => false,
            'created_by_user_id' => $admin->getKey(),
        ]);
        Laureate::query()->create([
            'laureate_period_id' => $period->getKey(),
            'cod_id' => $cod->getKey(),
            'rank' => 1,
            'selected_by_user_id' => $admin->getKey(),
            'selected_at' => now(),
        ]);

        $this->artisan('cods:purge --yes')->assertSuccessful();

        $this->assertSame(0, Cod::query()->count());
        $this->assertSame(0, Laureate::query()->count());
        $this->assertSame(0, LaureatePeriod::query()->count());
    }

    public function test_the_command_deletes_periods_even_without_cods(): void
    {
        $admin = User::factory()->admin()->create();
        LaureatePeriod::query()->create([
            'year' => 2026,
            'label' => 'Periode vide',
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
            'is_closed' => false,
            'created_by_user_id' => $admin->getKey(),
        ]);

        $this->artisan('cods:purge --yes')->assertSuccessful();

        $this->assertSame(0, LaureatePeriod::query()->count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $cod = $this->codWithChildren();
        CodNumberGenerator::raiseFloor((int) $cod->number_year, (int) $cod->number_seq);

        $this->artisan('cods:purge --dry-run')->assertSuccessful();

        $this->assertSame(1, Cod::query()->count());
        $this->assertSame(1, CodAttachment::query()->count());
        $this->assertNotEmpty(Storage::disk('private')->allFiles());
        $this->assertNotNull($cod->fresh());
        $this->assertSame((int) $cod->number_seq, CodNumberGenerator::floor((int) $cod->number_year));
    }

    public function test_the_numbering_counter_is_reset_after_purge(): void
    {
        // QA #5: after a purge the counter restarts at seq 1, rendered with
        // the currently stored pattern.
        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COD_NUMBER_PATTERN],
            ['value' => '{YYYY}-{SEQ:4}', 'type' => 'string'],
        );

        $cod = $this->codWithChildren();
        $year = (int) $cod->number_year;
        CodNumberGenerator::raiseFloor($year, (int) $cod->number_seq);

        $this->artisan('cods:purge --yes')->assertSuccessful();

        $this->assertSame(0, CodNumberGenerator::floor($year));

        $next = (new CodNumberGenerator)->next($year);
        $this->assertSame($year, $next['year']);
        $this->assertSame(1, $next['seq']);
        $this->assertSame(
            (new CodNumberGenerator)->format((new CodNumberGenerator)->pattern(), $year, 1),
            $next['number']
        );
        $this->assertSame("{$year}-0001", $next['number']);
    }

    public function test_nothing_is_deleted_when_there_is_no_cod(): void
    {
        $this->artisan('cods:purge --yes')->assertSuccessful();

        $this->assertSame(0, Cod::query()->count());
        $this->assertSame(0, CodNumberGenerator::floor((int) now()->year));
    }

    public function test_counter_floors_are_reset_even_without_cods_or_periods(): void
    {
        CodNumberGenerator::raiseFloor(2024, 78);
        CodNumberGenerator::raiseFloor(2025, 78);

        $this->artisan('cods:purge --yes')->assertSuccessful();

        $this->assertSame(0, CodNumberGenerator::floor(2024));
        $this->assertSame(0, CodNumberGenerator::floor(2025));
    }
}
