<?php

namespace Tests\Feature\Admin;

use App\Models\AppSetting;
use App\Models\CodStatus;
use App\Models\Department;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Admin reference data, user state and settings (architecture §5.1, §10).
 */
class ReferenceDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_open_the_administration(): void
    {
        $this->actingAs(User::factory()->inspector()->create())
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(__('admin.dashboard.title'));
    }

    public function test_every_admin_page_renders(): void
    {
        $admin = User::factory()->admin()->create();
        $department = Department::query()->where('code', 'MN')->firstOrFail();

        $urls = [
            route('admin.departments.index'),
            route('admin.departments.create'),
            route('admin.departments.edit', $department),
            route('admin.sites.index'),
            route('admin.sites.create'),
            route('admin.locations.index'),
            route('admin.locations.create'),
            route('admin.cod-types.index'),
            route('admin.cod-types.create'),
            route('admin.cod-statuses.index'),
            route('admin.settings.index'),
            route('admin.users.index'),
        ];

        foreach ($urls as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_a_department_can_be_created_with_trilingual_labels(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.departments.store'), [
                'code' => 'NEW',
                'name_fr' => 'Nouveau département',
                'name_en' => 'New department',
                'name_ar' => 'قسم جديد',
                'sort_order' => 99,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.departments.index'))
            ->assertSessionHasNoErrors();

        $department = Department::query()->where('code', 'NEW')->sole();
        $this->assertSame('New department', $department->name_en);
        $this->assertSame('قسم جديد', $department->name_ar);
        $this->assertTrue($department->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.departments.created',
            'auditable_id' => $department->getKey(),
            'actor_user_id' => $admin->getKey(),
        ]);
    }

    public function test_department_notification_emails_are_normalised_on_create(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.departments.store'), [
                'code' => 'MAIL1',
                'name_fr' => 'Département mail',
                'name_en' => 'Mail department',
                'name_ar' => 'قسم البريد',
                'notification_emails' => ' A@x.dz, b@y.dz ,a@X.dz ',
                'sort_order' => 98,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.departments.index'))
            ->assertSessionHasNoErrors();

        $department = Department::query()->where('code', 'MAIL1')->sole();
        $this->assertSame('A@x.dz, b@y.dz', $department->notification_emails);
        $this->assertSame(['A@x.dz', 'b@y.dz'], $department->notificationEmailAddresses());
    }

    public function test_empty_department_notification_emails_are_stored_as_null(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.departments.store'), [
                'code' => 'MAIL2',
                'name_fr' => 'Département sans mail',
                'name_en' => 'Mailless department',
                'name_ar' => 'قسم بدون بريد',
                'notification_emails' => '',
                'sort_order' => 97,
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $department = Department::query()->where('code', 'MAIL2')->sole();
        $this->assertNull($department->notification_emails);
        $this->assertSame([], $department->notificationEmailAddresses());
    }

    public function test_an_invalid_department_notification_email_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.departments.store'), [
                'code' => 'MAIL3',
                'name_fr' => 'Département invalide',
                'name_en' => 'Invalid department',
                'name_ar' => 'قسم غير صالح',
                'notification_emails' => 'foo,bar@x.dz',
                'sort_order' => 96,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('notification_emails');

        $this->assertDatabaseMissing('departments', ['code' => 'MAIL3']);
    }

    public function test_department_notification_emails_are_normalised_on_update(): void
    {
        $admin = User::factory()->admin()->create();
        $department = Department::query()->create([
            'code' => 'MAIL4',
            'name_fr' => 'Département à mettre à jour',
            'name_en' => 'Department to update',
            'name_ar' => 'قسم للتحديث',
            'notification_emails' => 'old@x.dz',
            'is_active' => true,
            'sort_order' => 95,
        ]);

        $this->actingAs($admin)
            ->put(route('admin.departments.update', $department), [
                'code' => 'MAIL4',
                'name_fr' => 'Département à mettre à jour',
                'name_en' => 'Department to update',
                'name_ar' => 'قسم للتحديث',
                'notification_emails' => ' c@z.dz , C@Z.dz , d@w.dz ',
                'sort_order' => 95,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.departments.index'))
            ->assertSessionHasNoErrors();

        $department->refresh();
        $this->assertSame('c@z.dz, d@w.dz', $department->notification_emails);
        $this->assertSame(['c@z.dz', 'd@w.dz'], $department->notificationEmailAddresses());
    }

    public function test_missing_translations_fall_back_to_french(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.departments.store'), [
            'code' => 'FALLBACK',
            'name_fr' => 'Repli',
            'name_en' => '',
            'name_ar' => '',
            'sort_order' => 0,
        ])->assertSessionHasNoErrors();

        $department = Department::query()->where('code', 'FALLBACK')->sole();
        $this->assertSame('Repli', $department->name_en);
        $this->assertSame('Repli', $department->name_ar);
    }

    public function test_a_department_in_use_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $department = Department::query()->where('code', 'MN')->firstOrFail();
        User::factory()->create(['department_id' => $department->getKey()]);

        $this->actingAs($admin)
            ->from(route('admin.departments.index'))
            ->delete(route('admin.departments.destroy', $department))
            ->assertRedirect(route('admin.departments.index'))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('departments', ['id' => $department->getKey()]);
    }

    public function test_an_unused_department_can_be_deleted_and_the_action_is_audited(): void
    {
        $admin = User::factory()->admin()->create();
        $department = Department::query()->create([
            'code' => 'ZZZ',
            'name_fr' => 'Temporaire',
            'name_en' => 'Temporary',
            'name_ar' => 'مؤقت',
            'is_active' => true,
            'sort_order' => 0,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.departments.destroy', $department))
            ->assertRedirect(route('admin.departments.index'));

        $this->assertDatabaseMissing('departments', ['id' => $department->getKey()]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.departments.deleted',
            'auditable_id' => $department->getKey(),
        ]);
    }

    public function test_the_automatic_site_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $other = Site::query()->where('code', Site::CODE_OTHER)->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.sites.index'))
            ->delete(route('admin.sites.destroy', $other))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('sites', ['id' => $other->getKey()]);
    }

    public function test_a_location_requires_an_existing_site(): void
    {
        $admin = User::factory()->admin()->create();
        $site = Site::query()->where('code', 'TFT')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.locations.store'), [
                'site_id' => 999999,
                'code' => 'LOC_X',
                'name_fr' => 'Lieu X',
                'sort_order' => 0,
            ])
            ->assertSessionHasErrors('site_id');

        $this->actingAs($admin)
            ->post(route('admin.locations.store'), [
                'site_id' => $site->getKey(),
                'code' => 'LOC_X',
                'name_fr' => 'Lieu X',
                'sort_order' => 0,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('locations', ['code' => 'LOC_X', 'site_id' => $site->getKey()]);
    }

    public function test_a_cod_status_code_is_immutable_but_its_labels_can_change(): void
    {
        $admin = User::factory()->admin()->create();
        $status = CodStatus::query()->where('code', CodStatus::CODE_LANCE)->firstOrFail();

        $this->actingAs($admin)
            ->put(route('admin.cod-statuses.update', $status), [
                'code' => 'hacked',
                'name_fr' => 'Lancée (modifiée)',
                'name_en' => 'Launched',
                'name_ar' => 'مُطلقة',
                'color' => '#123456',
                'sort_order' => 1,
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $status->refresh();
        $this->assertSame(CodStatus::CODE_LANCE, $status->code);
        $this->assertSame('Lancée (modifiée)', $status->name_fr);
        $this->assertSame('#123456', $status->color);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.cod_statuses.updated',
            'auditable_id' => $status->getKey(),
        ]);
    }

    public function test_the_numbering_pattern_and_settings_are_validated(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'cod_number_pattern' => 'INVALID',
                'default_theme' => 'night',
                'department_link_ttl_days' => 14,
            ])
            ->assertSessionHasErrors('cod_number_pattern');

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'cod_number_pattern' => 'HSE/{YYYY}/{SEQ:6}',
                'default_theme' => 'night',
                'department_link_ttl_days' => 14,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            'HSE/{YYYY}/{SEQ:6}',
            AppSetting::getValue(AppSetting::KEY_COD_NUMBER_PATTERN),
        );
        $this->assertSame('night', AppSetting::getValue(AppSetting::KEY_DEFAULT_THEME));
        $this->assertSame(14, AppSetting::getValue(AppSetting::KEY_DEPARTMENT_LINK_TTL_DAYS));
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.settings.updated']);
    }

    public function test_syslog_settings_are_saved_and_audited(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsPayload([
                AppSetting::KEY_SYSLOG_ENABLED => '1',
                AppSetting::KEY_SYSLOG_SERVER => '10.100.0.5',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('1', AppSetting::getValue(AppSetting::KEY_SYSLOG_ENABLED));
        $this->assertSame('10.100.0.5', AppSetting::getValue(AppSetting::KEY_SYSLOG_SERVER));

        $enabled = AppSetting::query()->where('key', AppSetting::KEY_SYSLOG_ENABLED)->firstOrFail();
        $server = AppSetting::query()->where('key', AppSetting::KEY_SYSLOG_SERVER)->firstOrFail();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.settings.updated',
            'auditable_type' => AppSetting::class,
            'auditable_id' => $enabled->getKey(),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.settings.updated',
            'auditable_type' => AppSetting::class,
            'auditable_id' => $server->getKey(),
        ]);

        // Unchecked switch: syslog_enabled absent from the request saves '0',
        // and a hostname is an accepted server value.
        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsPayload([
                AppSetting::KEY_SYSLOG_SERVER => 'graylog.internal',
            ]))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('0', AppSetting::getValue(AppSetting::KEY_SYSLOG_ENABLED));
        $this->assertSame('graylog.internal', AppSetting::getValue(AppSetting::KEY_SYSLOG_SERVER));
    }

    public function test_syslog_server_accepts_ip_and_hostname_and_rejects_invalid_values(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['10.100.0.28', 'graylog', 'graylog.internal.example', '2001:db8::1', '::1'] as $valid) {
            $this->actingAs($admin)
                ->put(route('admin.settings.update'), $this->settingsPayload([
                    AppSetting::KEY_SYSLOG_ENABLED => '1',
                    AppSetting::KEY_SYSLOG_SERVER => $valid,
                ]))
                ->assertSessionHasNoErrors();
            $this->assertSame($valid, AppSetting::getValue(AppSetting::KEY_SYSLOG_SERVER));
        }

        foreach ([
            'https://graylog.internal:514',
            'tcp://10.100.0.5',
            '10.100.0.5:514',
            'graylog.internal:514',
            '10.100.0.5/path',
            'graylog internal',
            // Note: no leading-space case — Laravel's TrimStrings middleware
            // trims outer whitespace before validation, so only inner
            // spaces/garbage are rejectable at this layer.
            'not a host!!',
            '999.999.999.999',
            'bad_host',
            '-graylog.internal',
        ] as $invalid) {
            $this->actingAs($admin)
                ->put(route('admin.settings.update'), $this->settingsPayload([
                    AppSetting::KEY_SYSLOG_SERVER => $invalid,
                ]))
                ->assertSessionHasErrors(AppSetting::KEY_SYSLOG_SERVER);
        }

        // Nothing invalid was persisted over the last valid value (::1).
        $this->assertSame('::1', AppSetting::getValue(AppSetting::KEY_SYSLOG_SERVER));
    }

    public function test_syslog_server_is_required_when_syslog_is_enabled(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsPayload([
                AppSetting::KEY_SYSLOG_ENABLED => '1',
                AppSetting::KEY_SYSLOG_SERVER => '',
            ]))
            ->assertSessionHasErrors(AppSetting::KEY_SYSLOG_SERVER);

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsPayload([
                AppSetting::KEY_SYSLOG_ENABLED => '1',
            ]))
            ->assertSessionHasErrors(AppSetting::KEY_SYSLOG_SERVER);

        // Disabled with an empty server is fine.
        $this->actingAs($admin)
            ->put(route('admin.settings.update'), $this->settingsPayload([
                AppSetting::KEY_SYSLOG_SERVER => '',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertSame('0', AppSetting::getValue(AppSetting::KEY_SYSLOG_ENABLED));
        $this->assertSame('', AppSetting::getValue(AppSetting::KEY_SYSLOG_SERVER));
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function settingsPayload(array $extra = []): array
    {
        return array_merge([
            'cod_number_pattern' => 'HSE/{YYYY}/{SEQ:6}',
            'default_theme' => 'night',
            'department_link_ttl_days' => 14,
        ], $extra);
    }

    public function test_the_company_logo_can_be_uploaded(): void
    {
        Storage::fake('public');
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'cod_number_pattern' => 'COD-{YYYY}-{SEQ:4}',
                'default_theme' => 'modern',
                'department_link_ttl_days' => 28,
                'company_logo' => UploadedFile::fake()->image('logo.png', 120, 60),
            ])
            ->assertSessionHasNoErrors();

        $path = AppSetting::getValue(AppSetting::KEY_COMPANY_LOGO_PATH);
        $this->assertSame('company/logo.png', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_an_admin_can_disable_and_enable_a_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.active', $user))
            ->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()->is_active);

        $this->actingAs($admin)
            ->patch(route('admin.users.active', $user->fresh()))
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.users.active.changed',
            'auditable_id' => $user->getKey(),
        ]);
    }

    public function test_the_local_admin_and_oneself_cannot_be_disabled(): void
    {
        $admin = User::factory()->admin()->create();
        $localAdmin = User::factory()->localAdmin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.users.active', $localAdmin))
            ->assertStatus(422);

        $this->actingAs($admin)
            ->patch(route('admin.users.active', $admin))
            ->assertStatus(422);

        $this->assertTrue($localAdmin->fresh()->is_active);
        $this->assertTrue($admin->fresh()->is_active);
    }
}
