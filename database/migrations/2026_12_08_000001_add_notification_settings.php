<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Notification toggles (one per type: creator, inspectors, admins).
     * Default enabled; administrators can disable each type in
     * Administration -> Settings. Checked before every send.
     */
    public function up(): void
    {
        foreach ([
            AppSetting::KEY_NOTIFY_CREATOR,
            AppSetting::KEY_NOTIFY_INSPECTORS,
            AppSetting::KEY_NOTIFY_ADMINS,
        ] as $key) {
            DB::table('app_settings')->insertOrIgnore([
                'key' => $key,
                'value' => '1',
                'type' => 'bool',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('app_settings')->whereIn('key', [
            AppSetting::KEY_NOTIFY_CREATOR,
            AppSetting::KEY_NOTIFY_INSPECTORS,
            AppSetting::KEY_NOTIFY_ADMINS,
        ])->delete();
    }
};
