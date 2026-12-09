<?php

namespace Tests\Feature;

use App\Jobs\SendCodNotificationJob;
use App\Mail\CodNotificationMail;
use App\Models\AppSetting;
use App\Models\Cod;
use App\Models\User;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Runtime branding: DB settings win over config/cod.php, which wins over
 * the shipped defaults. No company name is hardcoded in shipped code.
 */
class BrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_branding_falls_back_to_config_when_no_setting_is_stored(): void
    {
        config([
            'cod.branding.company_name' => 'Config Co',
            'cod.branding.app_name' => 'Config App',
        ]);

        $this->assertSame('Config Co', Branding::company());
        $this->assertSame('Config App', Branding::appName());
        $this->assertSame('Config Co Config App', Branding::fullName());
    }

    public function test_branding_prefers_the_database_setting_over_config(): void
    {
        config([
            'cod.branding.company_name' => 'Config Co',
            'cod.branding.app_name' => 'Config App',
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COMPANY_NAME],
            ['value' => '  Example Co  ', 'type' => 'string'],
        );
        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_APP_NAME],
            ['value' => 'HSE-COD', 'type' => 'string'],
        );

        $this->assertSame('Example Co', Branding::company());
        $this->assertSame('HSE-COD', Branding::appName());
        $this->assertSame('Example Co HSE-COD', Branding::fullName());
    }

    public function test_an_empty_database_setting_falls_back_to_config(): void
    {
        config([
            'cod.branding.company_name' => 'Config Co',
            'cod.branding.app_name' => 'Config App',
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COMPANY_NAME],
            ['value' => '   ', 'type' => 'string'],
        );
        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_APP_NAME],
            ['value' => '', 'type' => 'string'],
        );

        $this->assertSame('Config Co', Branding::company());
        $this->assertSame('Config App', Branding::appName());
    }

    public function test_the_notification_subject_uses_the_configured_company(): void
    {
        config(['cod.branding.company_name' => 'Fallback Co', 'cod.branding.app_name' => 'HSE-COD']);
        app()->setLocale('en');

        AppSetting::query()->updateOrCreate(
            ['key' => AppSetting::KEY_COMPANY_NAME],
            ['value' => 'Example Co', 'type' => 'string'],
        );

        $user = User::factory()->create(['email' => 'creator@example.com']);
        $cod = Cod::factory()->create(['initiator_id' => $user->getKey()]);

        $subject = (new CodNotificationMail($cod, $user, SendCodNotificationJob::TYPE_CREATOR_CREATED))->envelope()->subject;

        $this->assertStringContainsString('Example Co HSE-COD', (string) $subject);
        $this->assertStringContainsString($cod->number, (string) $subject);
    }

    public function test_an_admin_can_save_the_branding_names_from_the_settings_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), [
                'cod_number_pattern' => 'COD-{YYYY}-{SEQ:4}',
                'default_theme' => 'modern',
                'department_link_ttl_days' => 28,
                AppSetting::KEY_COMPANY_NAME => '  Example Co  ',
                AppSetting::KEY_APP_NAME => '  HSE-COD  ',
            ])
            ->assertRedirect();

        $this->assertSame('Example Co', AppSetting::getValue(AppSetting::KEY_COMPANY_NAME));
        $this->assertSame('HSE-COD', AppSetting::getValue(AppSetting::KEY_APP_NAME));
        $this->assertSame('Example Co HSE-COD', Branding::fullName());
    }
}
