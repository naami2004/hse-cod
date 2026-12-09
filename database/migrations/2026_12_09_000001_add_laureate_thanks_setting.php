<?php

use App\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Laureate thank-you toggle: default enabled; administrators can disable
     * it in Administration -> Settings. Checked before every send.
     */
    public function up(): void
    {
        DB::table('app_settings')->insertOrIgnore([
            'key' => AppSetting::KEY_NOTIFY_LAUREATE_THANKS,
            'value' => '1',
            'type' => 'bool',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('app_settings')->where('key', AppSetting::KEY_NOTIFY_LAUREATE_THANKS)->delete();
    }
};
