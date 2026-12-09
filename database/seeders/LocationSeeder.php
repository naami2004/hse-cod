<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Site;
use Illuminate\Database\Seeder;

/**
 * Exact reference data from the specification §9.3. Idempotent: keyed on `code`.
 * The French labels keep the spelling of the paper form (`Foyé`, `terain`, `Pecine`, `Controle`).
 */
class LocationSeeder extends Seeder
{
    /**
     * @var list<array{code: string, site_code: string, name_fr: string, name_en: string, name_ar: string, sort_order: int}>
     */
    public const LOCATIONS = [
        ['code' => 'HMD_BDV', 'site_code' => 'HMD', 'name_fr' => 'Base de vie', 'name_en' => 'Living Base', 'name_ar' => 'قاعدة الحياة', 'sort_order' => 1],
        ['code' => 'HMD_ADMIN', 'site_code' => 'HMD', 'name_fr' => 'Administration', 'name_en' => 'Administration', 'name_ar' => 'الإدارة', 'sort_order' => 2],
        ['code' => 'HMD_ADM_PJTFT2', 'site_code' => 'HMD', 'name_fr' => 'ADM Projet', 'name_en' => 'ADM Project', 'name_ar' => 'ADM Project', 'sort_order' => 3],
        ['code' => 'HMD_LOCAL_ITC', 'site_code' => 'HMD', 'name_fr' => 'Local ITC', 'name_en' => 'ITC Room', 'name_ar' => 'غرفة ITC', 'sort_order' => 4],
        ['code' => 'HMD_LOCAUX_TECH', 'site_code' => 'HMD', 'name_fr' => 'Locaux technique', 'name_en' => 'Technical Rooms', 'name_ar' => 'الغرف التقنية', 'sort_order' => 5],
        ['code' => 'HMD_CHAMBRES', 'site_code' => 'HMD', 'name_fr' => 'Chambres', 'name_en' => 'Rooms', 'name_ar' => 'الغرف', 'sort_order' => 6],
        ['code' => 'HMD_MAGASIN', 'site_code' => 'HMD', 'name_fr' => 'Magasin', 'name_en' => 'Warehouse', 'name_ar' => 'المستودع', 'sort_order' => 7],
        ['code' => 'HMD_MAINTENANCE', 'site_code' => 'HMD', 'name_fr' => 'Maintenance', 'name_en' => 'Maintenance', 'name_ar' => 'الصيانة', 'sort_order' => 8],
        ['code' => 'HMD_RESTAURANT', 'site_code' => 'HMD', 'name_fr' => 'Restaurant', 'name_en' => 'Restaurant', 'name_ar' => 'المطعم', 'sort_order' => 9],
        ['code' => 'HMD_FOYE', 'site_code' => 'HMD', 'name_fr' => 'Foyé', 'name_en' => 'Recreation Room', 'name_ar' => 'غرفة الاستراحة', 'sort_order' => 10],
        ['code' => 'HMD_TERRAIN_FOOT', 'site_code' => 'HMD', 'name_fr' => 'terain de foot', 'name_en' => 'Football Field', 'name_ar' => 'ملعب كرة القدم', 'sort_order' => 11],
        ['code' => 'HMD_TERRAIN_BASKET', 'site_code' => 'HMD', 'name_fr' => 'terain de basket', 'name_en' => 'Basketball Court', 'name_ar' => 'ملعب كرة السلة', 'sort_order' => 12],
        ['code' => 'HMD_SALLE_SPORTS', 'site_code' => 'HMD', 'name_fr' => 'Salle de sports', 'name_en' => 'Gym', 'name_ar' => 'قاعة الرياضة', 'sort_order' => 13],
        ['code' => 'HMD_AUTRE', 'site_code' => 'HMD', 'name_fr' => 'Autre', 'name_en' => 'Other', 'name_ar' => 'أخرى', 'sort_order' => 14],
        ['code' => 'TFT_BDV', 'site_code' => 'TFT', 'name_fr' => 'Base de vie', 'name_en' => 'Living Base', 'name_ar' => 'قاعدة الحياة', 'sort_order' => 15],
        ['code' => 'TFT_ADMIN', 'site_code' => 'TFT', 'name_fr' => 'Administration', 'name_en' => 'Administration', 'name_ar' => 'الإدارة', 'sort_order' => 16],
        ['code' => 'TFT_USINE', 'site_code' => 'TFT', 'name_fr' => 'Usine', 'name_en' => 'Plant', 'name_ar' => 'المصنع', 'sort_order' => 17],
        ['code' => 'TFT_SALLE_CONTROLE', 'site_code' => 'TFT', 'name_fr' => 'Salle de Controle', 'name_en' => 'Control Room', 'name_ar' => 'غرفة التحكم', 'sort_order' => 18],
        ['code' => 'TFT_LOCAL_ITC', 'site_code' => 'TFT', 'name_fr' => 'Local ITC', 'name_en' => 'ITC Room', 'name_ar' => 'غرفة ITC', 'sort_order' => 19],
        ['code' => 'TFT_LOCAL_ITC_BDV', 'site_code' => 'TFT', 'name_fr' => 'Local ITC BDV', 'name_en' => 'ITC Room Living Base', 'name_ar' => 'غرفة ITC قاعدة الحياة', 'sort_order' => 20],
        ['code' => 'TFT_LOCAUX_TECH', 'site_code' => 'TFT', 'name_fr' => 'Locaux technique', 'name_en' => 'Technical Rooms', 'name_ar' => 'الغرف التقنية', 'sort_order' => 21],
        ['code' => 'TFT_CHAMBRES', 'site_code' => 'TFT', 'name_fr' => 'Chambres', 'name_en' => 'Rooms', 'name_ar' => 'الغرف', 'sort_order' => 22],
        ['code' => 'TFT_MAGASIN', 'site_code' => 'TFT', 'name_fr' => 'Magasin', 'name_en' => 'Warehouse', 'name_ar' => 'المستودع', 'sort_order' => 23],
        ['code' => 'TFT_RESTAURANT', 'site_code' => 'TFT', 'name_fr' => 'Restaurant', 'name_en' => 'Restaurant', 'name_ar' => 'المطعم', 'sort_order' => 24],
        ['code' => 'TFT_FOYE', 'site_code' => 'TFT', 'name_fr' => 'Foyé', 'name_en' => 'Recreation Room', 'name_ar' => 'غرفة الاستراحة', 'sort_order' => 25],
        ['code' => 'TFT_PECINE', 'site_code' => 'TFT', 'name_fr' => 'Pecine', 'name_en' => 'Swimming Pool', 'name_ar' => 'المسبح', 'sort_order' => 26],
        ['code' => 'TFT_TERRAIN_FOOT', 'site_code' => 'TFT', 'name_fr' => 'terain de foot', 'name_en' => 'Football Field', 'name_ar' => 'ملعب كرة القدم', 'sort_order' => 27],
        ['code' => 'TFT_TERRAIN_BASKET', 'site_code' => 'TFT', 'name_fr' => 'terain de basket', 'name_en' => 'Basketball Court', 'name_ar' => 'ملعب كرة السلة', 'sort_order' => 28],
        ['code' => 'TFT_SALLE_SPORTS', 'site_code' => 'TFT', 'name_fr' => 'Salle de sports', 'name_en' => 'Gym', 'name_ar' => 'قاعة الرياضة', 'sort_order' => 29],
        ['code' => 'TFT_AUTRE', 'site_code' => 'TFT', 'name_fr' => 'Autre', 'name_en' => 'Other', 'name_ar' => 'أخرى', 'sort_order' => 30],
    ];

    public function run(): void
    {
        $siteIds = Site::query()->pluck('id', 'code');

        foreach (self::LOCATIONS as $location) {
            $siteCode = $location['site_code'];
            unset($location['site_code']);

            Location::updateOrCreate(
                ['code' => $location['code']],
                [
                    'site_id' => $siteIds[$siteCode],
                    'name_fr' => $location['name_fr'],
                    'name_en' => $location['name_en'],
                    'name_ar' => $location['name_ar'],
                    'sort_order' => $location['sort_order'],
                    'is_active' => true,
                ]
            );
        }
    }
}
