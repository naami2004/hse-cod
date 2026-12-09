<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use Illuminate\Database\Seeder;

/**
 * Default application settings (architecture §2.2.13). Idempotent: keyed on `key`.
 */
class AppSettingSeeder extends Seeder
{
    /**
     * @var list<array{key: string, value: string|null, type: string}>
     */
    public const SETTINGS = [
        ['key' => AppSetting::KEY_COD_NUMBER_PATTERN, 'value' => 'COD-{YYYY}-{SEQ:4}', 'type' => 'string'],
        ['key' => AppSetting::KEY_COMPANY_LOGO_PATH, 'value' => null, 'type' => 'file'],
        ['key' => AppSetting::KEY_DEFAULT_THEME, 'value' => 'modern', 'type' => 'string'],
        ['key' => AppSetting::KEY_DEPARTMENT_LINK_TTL_DAYS, 'value' => '28', 'type' => 'int'],
        ['key' => AppSetting::KEY_NOTIFY_CREATOR, 'value' => '1', 'type' => 'bool'],
        ['key' => AppSetting::KEY_NOTIFY_INSPECTORS, 'value' => '1', 'type' => 'bool'],
        ['key' => AppSetting::KEY_NOTIFY_ADMINS, 'value' => '1', 'type' => 'bool'],
    ];

    public function run(): void
    {
        foreach (self::SETTINGS as $setting) {
            AppSetting::updateOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
