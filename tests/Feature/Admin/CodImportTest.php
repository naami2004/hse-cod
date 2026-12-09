<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\AppSetting;
use App\Models\AuditLog;
use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\CodType;
use App\Models\Department;
use App\Models\Location;
use App\Models\Site;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CodImportService;
use App\Services\CodNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;

class CodImportTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function inspector(): User
    {
        return User::factory()->inspector()->create();
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|null>>  $rows
     */
    private function makeXlsx(array $headers, array $rows, string $name = 'import.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('COD');

        foreach (array_values($headers) as $index => $header) {
            $sheet->setCellValueExplicit([$index + 1, 1], (string) $header, DataType::TYPE_STRING);
        }

        $line = 1;
        foreach ($rows as $row) {
            $line++;
            foreach (array_values($row) as $index => $value) {
                $sheet->setCellValueExplicit([$index + 1, $line], (string) ($value ?? ''), DataType::TYPE_STRING);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'cod-import-');
        $xlsxPath = $path.'.xlsx';
        (new Xlsx($spreadsheet))->save($xlsxPath);
        $spreadsheet->disconnectWorksheets();
        @unlink($path);

        return new UploadedFile($xlsxPath, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /**
     * @return list<string>
     */
    private function headers(string $locale): array
    {
        $keys = [
            'number', 'type', 'status', 'site', 'location', 'observed_date', 'observed_time',
            'observation', 'immediate_corrective_actions', 'hse_informed', 'improvement_proposal',
            'observer_name', 'observer_department', 'observer_service', 'responsible_department',
            'preventive_curative_actions', 'potential_risk_gte3', 'reveil_report_number',
            'created_at', 'closed_at',
        ];

        return array_map(static fn (string $key): string => (string) __("cod.fields.$key", [], $locale), $keys);
    }

    /**
     * @return array<string, string|null>
     */
    private function baseRow(string $locale): array
    {
        $type = CodType::query()->where('code', 'anomalie')->firstOrFail();
        $status = CodStatus::query()->where('code', CodStatus::CODE_LANCE)->firstOrFail();
        $site = Site::query()->where('code', 'TFT')->firstOrFail();
        $location = Location::query()->where('code', 'TFT_USINE')->firstOrFail();
        $department = Department::query()->where('code', 'HSE')->firstOrFail();
        $yes = $locale === 'en' ? 'Yes' : ($locale === 'ar' ? 'نعم' : 'Oui');
        $no = $locale === 'en' ? 'No' : ($locale === 'ar' ? 'لا' : 'Non');

        return [
            'number' => 'COD-2020-0001',
            'type' => $type->displayName($locale),
            'status' => $status->displayName($locale),
            'site' => $site->displayName($locale),
            'location' => $location->displayName($locale),
            'observed_date' => '15/03/2020',
            'observed_time' => '10:30',
            'observation' => 'Observation importee',
            'immediate_corrective_actions' => 'Action immediate',
            'hse_informed' => $yes,
            'improvement_proposal' => 'Proposition',
            'observer_name' => 'Jean Dupont',
            'observer_department' => $department->displayName($locale),
            'observer_service' => 'Atelier',
            'responsible_department' => $department->displayName($locale),
            'preventive_curative_actions' => 'Action preventive',
            'potential_risk_gte3' => '',
            'reveil_report_number' => 'REV-1',
            'created_at' => '15/03/2020 08:00',
            'closed_at' => '',
        ];
    }

    /**
     * @param  array<string, string|null>  $overrides
     * @return list<string|null>
     */
    private function row(array $overrides = [], string $locale = 'fr'): array
    {
        $base = array_merge($this->baseRow($locale), $overrides);

        return array_values($base);
    }

    private function importFile(UploadedFile $file): TestResponse
    {
        return $this->post(route('admin.cod-import.preview'), [
            'file' => $file,
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.cod-import.index'))->assertRedirect(route('login'));
    }

    public function test_inspector_and_user_get_403_admin_gets_200(): void
    {
        $this->actingAs($this->inspector())->get(route('admin.cod-import.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => UserRole::User]))->get(route('admin.cod-import.index'))->assertForbidden();
        $this->actingAs($this->admin())->get(route('admin.cod-import.index'))->assertOk();
    }

    public function test_valid_fr_file_imports_rows_and_preserves_original_data(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $locale = 'fr';
        $headers = $this->headers($locale);
        $row1 = $this->row(['number' => 'COD-2019-0007', 'observed_date' => '01/02/2019', 'observed_time' => '09:15', 'created_at' => '01/02/2019 10:00', 'closed_at' => '02/02/2019 11:30', 'potential_risk_gte3' => ''], $locale);
        $row2 = $this->row(['number' => 'COD-2020-0003', 'observed_date' => '05/06/2020', 'hse_informed' => 'Non', 'created_at' => '05/06/2020 07:00'], $locale);
        $file = $this->makeXlsx($headers, [$row1, $row2]);

        $preview = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
        $preview->assertOk();
        $preview->assertSee('COD-2019-0007');
        $preview->assertSee('COD-2020-0003');

        $confirm = $this->actingAs($admin)->post(route('admin.cod-import.confirm'));
        $confirm->assertRedirect(route('admin.cod-import.index'));
        $confirm->assertSessionHas('success');

        $this->assertDatabaseCount('cods', 2);

        $first = Cod::query()->where('number', 'COD-2019-0007')->firstOrFail();
        $type = CodType::query()->where('code', 'anomalie')->firstOrFail();
        $status = CodStatus::query()->where('code', CodStatus::CODE_LANCE)->firstOrFail();
        $site = Site::query()->where('code', 'TFT')->firstOrFail();
        $location = Location::query()->where('code', 'TFT_USINE')->firstOrFail();
        $department = Department::query()->where('code', 'HSE')->firstOrFail();

        $this->assertSame($type->id, $first->cod_type_id);
        $this->assertSame($status->id, $first->status_id);
        $this->assertSame($site->id, $first->site_id);
        $this->assertSame($location->id, $first->location_id);
        $this->assertSame('2019-02-01', $first->observed_date?->format('Y-m-d'));
        $this->assertSame('09:15', substr((string) $first->observed_time, 0, 5));
        $this->assertTrue($first->hse_informed);
        $this->assertNull($first->potential_risk_gte3);
        $this->assertSame(2019, $first->number_year);
        $this->assertSame(7, $first->number_seq);
        $this->assertSame('2019-02-01 10:00:00', DB::table('cods')->where('number', 'COD-2019-0007')->value('created_at'));
        $this->assertSame('2019-02-02 11:30:00', DB::table('cods')->where('number', 'COD-2019-0007')->value('closed_at'));
        $this->assertSame('01/02/2019 10:00', $first->created_at?->format('d/m/Y H:i'));

        $second = Cod::query()->where('number', 'COD-2020-0003')->firstOrFail();
        $this->assertFalse($second->hse_informed);
        $this->assertSame($department->id, $second->observer_department_id);
        $this->assertSame($department->id, $second->responsible_department_id);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'cod.imported',
            'actor_user_id' => $admin->id,
        ]);
        $audit = AuditLog::query()->where('action', 'cod.imported')->latest('id')->firstOrFail();
        $this->assertSame(2, $audit->new_values['rows'] ?? null);
    }

    public function test_same_file_with_en_headers_imports(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('en');
        $row = $this->row(['number' => 'COD-2021-0001', 'hse_informed' => 'Yes', 'potential_risk_gte3' => 'No', 'created_at' => '10/04/2021 09:00', 'closed_at' => ''], 'en');
        $file = $this->makeXlsx($headers, [$row]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])->assertOk();
        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))->assertRedirect(route('admin.cod-import.index'));

        $cod = Cod::query()->where('number', 'COD-2021-0001')->firstOrFail();
        $this->assertTrue($cod->hse_informed);
        $this->assertFalse($cod->potential_risk_gte3);
    }

    public function test_same_file_with_ar_headers_imports(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('ar');
        $row = $this->row(['number' => 'COD-2022-0001', 'hse_informed' => 'نعم', 'potential_risk_gte3' => 'لا', 'created_at' => '10/04/2022 09:00', 'closed_at' => ''], 'ar');
        $file = $this->makeXlsx($headers, [$row]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])->assertOk();
        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))->assertRedirect(route('admin.cod-import.index'));

        $cod = Cod::query()->where('number', 'COD-2022-0001')->firstOrFail();
        $this->assertTrue($cod->hse_informed);
        $this->assertFalse($cod->potential_risk_gte3);
    }

    public function test_number_already_in_database_rejects_whole_file(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        Cod::factory()->create([
            'number' => 'COD-2020-0099',
            'number_year' => 2020,
            'number_seq' => 99,
        ]);

        $headers = $this->headers('fr');
        $file = $this->makeXlsx($headers, [
            $this->row(['number' => 'COD-2020-0099']),
            $this->row(['number' => 'COD-2020-0100']),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
        $response->assertOk();
        $response->assertSee('COD-2020-0099');
        $response->assertSee('2'); // excel row number
        $this->assertDatabaseCount('cods', 1);
    }

    public function test_duplicate_number_inside_file_rejects_whole_file(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('fr');
        $file = $this->makeXlsx($headers, [
            $this->row(['number' => 'COD-2020-0001']),
            $this->row(['number' => 'COD-2020-0001']),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
        $response->assertOk();
        $response->assertSee('COD-2020-0001');
        $this->assertDatabaseCount('cods', 0);
    }

    public function test_unknown_type_site_or_status_rejects_whole_file(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('fr');

        foreach ([
            ['type' => 'TYPE_INCONNU'],
            ['site' => 'SITE_INCONNU'],
            ['status' => 'STATUT_INCONNU'],
        ] as $override) {
            $file = $this->makeXlsx($headers, [$this->row($override)]);
            $response = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
            $response->assertOk();
            $response->assertSee((string) array_values($override)[0]);
            $this->assertDatabaseCount('cods', 0);
        }
    }

    public function test_every_offending_row_is_reported_with_its_excel_row_number(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $file = $this->makeXlsx($this->headers('fr'), [
            // Excel row 2: unknown type.
            $this->row(['number' => 'COD-2020-0001', 'type' => 'TYPE_INCONNU']),
            // Excel row 3: impossible date.
            $this->row(['number' => 'COD-2020-0002', 'observed_date' => '31/02/2026']),
            // Excel row 4: duplicate of row 2 inside the same file.
            $this->row(['number' => 'COD-2020-0001']),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);

        $response->assertOk();
        $response->assertSee(__('cod_import.errors_title'));
        $response->assertSee('Ligne 2');
        $response->assertSee('Ligne 3');
        $response->assertSee('Ligne 4');
        $response->assertSee('TYPE_INCONNU');
        $response->assertSee('31/02/2026');
        $response->assertSee('ligne 2');
        $this->assertDatabaseCount('cods', 0);
    }

    public function test_unknown_references_never_create_reference_rows(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $counts = static fn (): array => [
            'cod_types' => DB::table('cod_types')->count(),
            'cod_statuses' => DB::table('cod_statuses')->count(),
            'sites' => DB::table('sites')->count(),
            'locations' => DB::table('locations')->count(),
            'departments' => DB::table('departments')->count(),
        ];

        $before = $counts();

        $file = $this->makeXlsx($this->headers('fr'), [
            $this->row([
                'number' => 'COD-2020-0077',
                'type' => 'TYPE_INCONNU',
                'site' => 'SITE_INCONNU',
                'status' => 'STATUT_INCONNU',
                'observer_department' => 'DEPARTEMENT_INCONNU',
                'location' => 'Lieu totalement inconnu',
            ]),
        ]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])
            ->assertOk()
            ->assertSee(__('cod_import.errors_title'));

        $this->assertSame($before, $counts(), 'The import must never create reference data.');
        $this->assertDatabaseCount('cods', 0);
        $this->assertDatabaseMissing('locations', ['name_fr' => 'Lieu totalement inconnu']);
    }

    public function test_import_raises_the_number_floor_for_every_imported_year(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $file = $this->makeXlsx($this->headers('fr'), [
            $this->row(['number' => 'COD-2019-0007']),
            $this->row(['number' => 'COD-2021-0004']),
        ]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])->assertOk();
        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))->assertRedirect(route('admin.cod-import.index'));

        $this->assertDatabaseCount('cods', 2);
        $this->assertSame('COD-2019-0008', app(CodNumberGenerator::class)->next(2019)['number']);
        $this->assertSame('COD-2021-0005', app(CodNumberGenerator::class)->next(2021)['number']);
    }

    public function test_a_failure_during_the_write_rolls_back_every_row(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $file = $this->makeXlsx($this->headers('fr'), [
            $this->row(['number' => 'COD-2019-0007']),
            $this->row(['number' => 'COD-2019-0008']),
        ]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])->assertOk();

        // Force the audit write (inside the same transaction) to fail: the two
        // COD rows and the raised floor must roll back with it.
        $this->mock(AuditLogger::class, function (MockInterface $mock): void {
            $mock->shouldReceive('log')->andThrow(new RuntimeException('audit unavailable'));
        });

        $response = $this->actingAs($admin)->post(route('admin.cod-import.confirm'));

        $response->assertRedirect(route('admin.cod-import.index'));
        $response->assertSessionHasErrors('file');
        $response->assertSessionMissing(CodImportService::SESSION_KEY);
        $this->assertDatabaseCount('cods', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'cod.imported']);
        $this->assertSame(0, CodNumberGenerator::floor(2019));
    }

    public function test_unknown_location_text_is_stored_as_location_free_text(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('fr');
        $file = $this->makeXlsx($headers, [
            $this->row(['number' => 'COD-2020-0055', 'location' => 'Lieu inconnu externe']),
        ]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])->assertOk();
        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))->assertRedirect(route('admin.cod-import.index'));

        $cod = Cod::query()->where('number', 'COD-2020-0055')->firstOrFail();
        $this->assertNull($cod->location_id);
        $this->assertSame('Lieu inconnu externe', $cod->location_free_text);
    }

    public function test_anonyme_observer_sets_anonymous_flag(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('fr');
        $file = $this->makeXlsx($headers, [
            $this->row(['number' => 'COD-2020-0066', 'observer_name' => 'Anonyme']),
        ]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])->assertOk();
        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))->assertRedirect(route('admin.cod-import.index'));

        $cod = Cod::query()->where('number', 'COD-2020-0066')->firstOrFail();
        $this->assertTrue($cod->is_anonymous);
        $this->assertNull($cod->observer_name);
    }

    public function test_missing_required_header_column_is_rejected(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('fr');
        $headers = array_values(array_filter($headers, static fn (string $h): bool => $h !== __('cod.fields.observation', [], 'fr')));
        $row = $this->row(['number' => 'COD-2020-0001']);
        // remove observation (8th column, index 7)
        unset($row[7]);
        $row = array_values($row);
        $file = $this->makeXlsx($headers, [$row]);

        $response = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
        $response->assertOk();
        $response->assertSee('observation');
        $this->assertDatabaseCount('cods', 0);
    }

    public function test_impossible_date_is_rejected(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('fr');
        $file = $this->makeXlsx($headers, [
            $this->row(['number' => 'COD-2020-0001', 'observed_date' => '31/02/2026']),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
        $response->assertOk();
        $response->assertSee('31/02/2026');
        $this->assertDatabaseCount('cods', 0);
    }

    public function test_non_xlsx_upload_is_rejected(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $file = UploadedFile::fake()->create('import.pdf', 10, 'application/pdf');

        $response = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
        $response->assertSessionHasErrors('file');
        $this->assertDatabaseCount('cods', 0);
    }

    public function test_import_raises_number_floor(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $headers = $this->headers('fr');
        $file = $this->makeXlsx($headers, [
            $this->row(['number' => 'COD-2019-0007']),
        ]);

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file])->assertOk();
        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))->assertRedirect(route('admin.cod-import.index'));

        $this->assertSame('COD-2019-0008', app(CodNumberGenerator::class)->next(2019)['number']);
    }

    public function test_a_number_following_the_configured_pattern_keeps_its_year_and_sequence(): void
    {
        Storage::fake('local');
        // The numbering pattern is an admin setting (AppSetting), and the
        // sequence may come before the year. The import must use the same
        // effective pattern as CodNumberGenerator, not a hard-coded default.
        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COD_NUMBER_PATTERN],
            ['value' => '{SEQ:4}/{YYYY}', 'type' => 'string'],
        );

        $admin = $this->admin();
        $file = $this->makeXlsx($this->headers('fr'), [
            $this->row(['number' => '0007/2019', 'created_at' => '01/02/2019 10:00']),
        ]);

        $preview = $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $file]);
        $preview->assertOk();
        $preview->assertDontSee(__('cod_import.errors_title'));

        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))
            ->assertRedirect(route('admin.cod-import.index'))
            ->assertSessionHas('success');

        $cod = Cod::query()->where('number', '0007/2019')->firstOrFail();
        $this->assertSame(2019, $cod->number_year);
        $this->assertSame(7, $cod->number_seq);
        $this->assertSame('0008/2019', app(CodNumberGenerator::class)->next(2019)['number']);
    }

    public function test_confirm_without_valid_preview_session_redirects_with_no_writes(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('admin.cod-import.confirm'));
        $response->assertRedirect(route('admin.cod-import.index'));
        $this->assertDatabaseCount('cods', 0);
    }

    public function test_a_file_exported_by_the_app_can_be_imported_back_unchanged(): void
    {
        Storage::fake('local');
        $admin = $this->admin();

        $department = Department::query()->where('code', 'HSE')->firstOrFail();
        $location = Location::query()->where('code', 'TFT_USINE')->firstOrFail();

        $cod = Cod::factory()->create([
            'location_id' => $location->getKey(),
            'location_free_text' => null,
            'observed_date' => '2019-02-01',
            'observed_time' => '10:30:00',
            'observation' => 'Observation export import',
            'immediate_corrective_actions' => 'Action immediate',
            'improvement_proposal' => 'Proposition',
            'hse_informed' => true,
            'potential_risk_gte3' => null,
            'is_anonymous' => false,
            'observer_name' => 'Jean Export',
            'observer_department_id' => $department->getKey(),
            'observer_service' => 'Atelier',
            'responsible_department_id' => $department->getKey(),
            'preventive_curative_actions' => 'Action preventive',
            'reveil_report_number' => 'REV-42',
            'created_at' => '2019-02-01 10:00:00',
        ]);

        $export = $this->actingAs($admin)->get(route('cods.export.xlsx'));
        $export->assertOk();

        $base = tempnam(sys_get_temp_dir(), 'cod-export-');
        $tempFile = $base.'.xlsx';
        @rename($base, $tempFile);
        file_put_contents($tempFile, $export->streamedContent());
        $uploaded = new UploadedFile($tempFile, 'export.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $original = [
            'number' => $cod->number,
            'cod_type_id' => $cod->cod_type_id,
            'status_id' => $cod->status_id,
            'site_id' => $cod->site_id,
            'location_id' => $cod->location_id,
            'observed_date' => $cod->observed_date?->format('Y-m-d'),
            'observed_time' => substr((string) $cod->observed_time, 0, 5),
            'observation' => $cod->observation,
            'immediate_corrective_actions' => $cod->immediate_corrective_actions,
            'improvement_proposal' => $cod->improvement_proposal,
            'hse_informed' => $cod->hse_informed,
            'potential_risk_gte3' => $cod->potential_risk_gte3,
            'observer_name' => $cod->observer_name,
            'observer_department_id' => $cod->observer_department_id,
            'observer_service' => $cod->observer_service,
            'responsible_department_id' => $cod->responsible_department_id,
            'preventive_curative_actions' => $cod->preventive_curative_actions,
            'reveil_report_number' => $cod->reveil_report_number,
            'created_at' => $cod->created_at?->format('d/m/Y H:i'),
        ];

        $cod->delete();

        $this->actingAs($admin)->post(route('admin.cod-import.preview'), ['file' => $uploaded])->assertOk();
        $this->actingAs($admin)->post(route('admin.cod-import.confirm'))
            ->assertRedirect(route('admin.cod-import.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('cods', 1);

        $reloaded = Cod::query()->where('number', $original['number'])->firstOrFail();

        $this->assertSame($original['number'], $reloaded->number);
        $this->assertSame($original['cod_type_id'], $reloaded->cod_type_id);
        $this->assertSame($original['status_id'], $reloaded->status_id);
        $this->assertSame($original['site_id'], $reloaded->site_id);
        $this->assertSame($original['location_id'], $reloaded->location_id);
        $this->assertSame($original['observed_date'], $reloaded->observed_date?->format('Y-m-d'));
        $this->assertSame($original['observed_time'], substr((string) $reloaded->observed_time, 0, 5));
        $this->assertSame($original['observation'], $reloaded->observation);
        $this->assertSame($original['immediate_corrective_actions'], $reloaded->immediate_corrective_actions);
        $this->assertSame($original['improvement_proposal'], $reloaded->improvement_proposal);
        $this->assertSame($original['hse_informed'], (bool) $reloaded->hse_informed);
        $this->assertSame($original['potential_risk_gte3'], $reloaded->potential_risk_gte3);
        $this->assertSame($original['observer_name'], $reloaded->observer_name);
        $this->assertSame($original['observer_department_id'], $reloaded->observer_department_id);
        $this->assertSame($original['observer_service'], $reloaded->observer_service);
        $this->assertSame($original['responsible_department_id'], $reloaded->responsible_department_id);
        $this->assertSame($original['preventive_curative_actions'], $reloaded->preventive_curative_actions);
        $this->assertSame($original['reveil_report_number'], $reloaded->reveil_report_number);
        $this->assertSame($original['created_at'], $reloaded->created_at?->format('d/m/Y H:i'));

        @unlink($tempFile);
    }
}
