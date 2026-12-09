<?php

namespace Database\Seeders;

use App\Models\Site;
use Illuminate\Database\Seeder;

/**
 * Exact reference data from the specification §9.1. Idempotent: keyed on `code`.
 */
class SiteSeeder extends Seeder
{
    /**
     * @var list<array{code: string, name_fr: string, name_en: string, name_ar: string, sort_order: int}>
     */
    public const SITES = [
        ['code' => 'HMD', 'name_fr' => 'HMD', 'name_en' => 'HMD', 'name_ar' => 'HMD', 'sort_order' => 1],
        ['code' => 'TFT', 'name_fr' => 'TFT', 'name_en' => 'TFT', 'name_ar' => 'TFT', 'sort_order' => 2],
        ['code' => 'AUTRE', 'name_fr' => 'AUTRE', 'name_en' => 'OTHER', 'name_ar' => 'أخرى', 'sort_order' => 3],
    ];

    public function run(): void
    {
        foreach (self::SITES as $site) {
            Site::updateOrCreate(['code' => $site['code']], $site + ['is_active' => true]);
        }
    }
}
