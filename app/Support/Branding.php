<?php

namespace App\Support;

use App\Models\AppSetting;

/**
 * Runtime company/app branding. Database settings win, then
 * config/cod.php (`cod.branding`, fed by COMPANY_NAME / APP_NAME),
 * then the shipped generic defaults. No company name is hardcoded.
 */
final class Branding
{
    public static function company(): string
    {
        $value = trim((string) AppSetting::getValue(AppSetting::KEY_COMPANY_NAME, ''));

        return $value !== '' ? $value : (string) config('cod.branding.company_name', 'Company');
    }

    public static function appName(): string
    {
        $value = trim((string) AppSetting::getValue(AppSetting::KEY_APP_NAME, ''));

        return $value !== '' ? $value : (string) config('cod.branding.app_name', 'HSE-COD');
    }

    public static function fullName(): string
    {
        return trim(self::company().' '.self::appName());
    }
}
