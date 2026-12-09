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
        ['code' => 'HMD_BDV', 'site_code' => 'HMD', 'name_fr' => 'HMD Base de vie', 'name_en' => 'HMD Living Base', 'name_ar' => 'HMD قاعدة الحياة', 'sort_order' => 1],
        ['code' => 'HMD_ADMIN', 'site_code' => 'HMD', 'name_fr' => 'HMD Administration', 'name_en' => 'HMD Administration', 'name_ar' => 'HMD الإدارة', 'sort_order' => 2],
        ['code' => 'HMD_ADM_PJTFT2', 'site_code' => 'HMD', 'name_fr' => 'HMD ADM PJTFT2', 'name_en' => 'HMD ADM PJTFT2', 'name_ar' => 'HMD ADM PJTFT2', 'sort_order' => 3],
        ['code' => 'HMD_LOCAL_ITC', 'site_code' => 'HMD', 'name_fr' => 'HMD Local ITC', 'name_en' => 'HMD ITC Room', 'name_ar' => 'HMD غرفة ITC', 'sort_order' => 4],
        ['code' => 'HMD_LOCAUX_TECH', 'site_code' => 'HMD', 'name_fr' => 'HMD Locaux technique', 'name_en' => 'HMD Technical Rooms', 'name_ar' => 'HMD الغرف التقنية', 'sort_order' => 5],
        ['code' => 'HMD_CHAMBRES', 'site_code' => 'HMD', 'name_fr' => 'HMD Chambres', 'name_en' => 'HMD Rooms', 'name_ar' => 'HMD الغرف', 'sort_order' => 6],
        ['code' => 'HMD_MAGASIN', 'site_code' => 'HMD', 'name_fr' => 'HMD Magasin', 'name_en' => 'HMD Warehouse', 'name_ar' => 'HMD المستودع', 'sort_order' => 7],
        ['code' => 'HMD_MAINTENANCE', 'site_code' => 'HMD', 'name_fr' => 'HMD Maintenance', 'name_en' => 'HMD Maintenance', 'name_ar' => 'HMD الصيانة', 'sort_order' => 8],
        ['code' => 'HMD_RESTAURANT', 'site_code' => 'HMD', 'name_fr' => 'HMD Restaurant', 'name_en' => 'HMD Restaurant', 'name_ar' => 'HMD المطعم', 'sort_order' => 9],
        ['code' => 'HMD_FOYE', 'site_code' => 'HMD', 'name_fr' => 'HMD Foyé', 'name_en' => 'HMD Recreation Room', 'name_ar' => 'HMD غرفة الاستراحة', 'sort_order' => 10],
        ['code' => 'HMD_TERRAIN_FOOT', 'site_code' => 'HMD', 'name_fr' => 'HMD terain de foot', 'name_en' => 'HMD Football Field', 'name_ar' => 'HMD ملعب كرة القدم', 'sort_order' => 11],
        ['code' => 'HMD_TERRAIN_BASKET', 'site_code' => 'HMD', 'name_fr' => 'HMD terain de basket', 'name_en' => 'HMD Basketball Court', 'name_ar' => 'HMD ملعب كرة السلة', 'sort_order' => 12],
        ['code' => 'HMD_SALLE_SPORTS', 'site_code' => 'HMD', 'name_fr' => 'HMD Salle de sports', 'name_en' => 'HMD Gym', 'name_ar' => 'HMD قاعة الرياضة', 'sort_order' => 13],
        ['code' => 'HMD_AUTRE', 'site_code' => 'HMD', 'name_fr' => 'HMD Autre', 'name_en' => 'HMD Other', 'name_ar' => 'HMD أخرى', 'sort_order' => 14],
        ['code' => 'TFT_BDV', 'site_code' => 'TFT', 'name_fr' => 'TFT Base de vie', 'name_en' => 'TFT Living Base', 'name_ar' => 'TFT قاعدة الحياة', 'sort_order' => 15],
        ['code' => 'TFT_ADMIN', 'site_code' => 'TFT', 'name_fr' => 'TFT Administration', 'name_en' => 'TFT Administration', 'name_ar' => 'TFT الإدارة', 'sort_order' => 16],
        ['code' => 'TFT_USINE', 'site_code' => 'TFT', 'name_fr' => 'TFT Usine', 'name_en' => 'TFT Plant', 'name_ar' => 'TFT المصنع', 'sort_order' => 17],
        ['code' => 'TFT_SALLE_CONTROLE', 'site_code' => 'TFT', 'name_fr' => 'TFT Salle de Controle', 'name_en' => 'TFT Control Room', 'name_ar' => 'TFT غرفة التحكم', 'sort_order' => 18],
        ['code' => 'TFT_LOCAL_ITC', 'site_code' => 'TFT', 'name_fr' => 'TFT Local ITC', 'name_en' => 'TFT ITC Room', 'name_ar' => 'TFT غرفة ITC', 'sort_order' => 19],
        ['code' => 'TFT_LOCAL_ITC_BDV', 'site_code' => 'TFT', 'name_fr' => 'TFT Local ITC BDV', 'name_en' => 'TFT ITC Room Living Base', 'name_ar' => 'TFT غرفة ITC قاعدة الحياة', 'sort_order' => 20],
        ['code' => 'TFT_LOCAUX_TECH', 'site_code' => 'TFT', 'name_fr' => 'TFT Locaux technique', 'name_en' => 'TFT Technical Rooms', 'name_ar' => 'TFT الغرف التقنية', 'sort_order' => 21],
        ['code' => 'TFT_CHAMBRES', 'site_code' => 'TFT', 'name_fr' => 'TFT Chambres', 'name_en' => 'TFT Rooms', 'name_ar' => 'TFT الغرف', 'sort_order' => 22],
        ['code' => 'TFT_MAGASIN', 'site_code' => 'TFT', 'name_fr' => 'TFT Magasin', 'name_en' => 'TFT Warehouse', 'name_ar' => 'TFT المستودع', 'sort_order' => 23],
        ['code' => 'TFT_RESTAURANT', 'site_code' => 'TFT', 'name_fr' => 'TFT Restaurant', 'name_en' => 'TFT Restaurant', 'name_ar' => 'TFT المطعم', 'sort_order' => 24],
        ['code' => 'TFT_FOYE', 'site_code' => 'TFT', 'name_fr' => 'TFT Foyé', 'name_en' => 'TFT Recreation Room', 'name_ar' => 'TFT غرفة الاستراحة', 'sort_order' => 25],
        ['code' => 'TFT_PECINE', 'site_code' => 'TFT', 'name_fr' => 'TFT Pecine', 'name_en' => 'TFT Swimming Pool', 'name_ar' => 'TFT المسبح', 'sort_order' => 26],
        ['code' => 'TFT_TERRAIN_FOOT', 'site_code' => 'TFT', 'name_fr' => 'TFT terain de foot', 'name_en' => 'TFT Football Field', 'name_ar' => 'TFT ملعب كرة القدم', 'sort_order' => 27],
        ['code' => 'TFT_TERRAIN_BASKET', 'site_code' => 'TFT', 'name_fr' => 'TFT terain de basket', 'name_en' => 'TFT Basketball Court', 'name_ar' => 'TFT ملعب كرة السلة', 'sort_order' => 28],
        ['code' => 'TFT_SALLE_SPORTS', 'site_code' => 'TFT', 'name_fr' => 'TFT Salle de sports', 'name_en' => 'TFT Gym', 'name_ar' => 'TFT قاعة الرياضة', 'sort_order' => 29],
        ['code' => 'TFT_AUTRE', 'site_code' => 'TFT', 'name_fr' => 'TFT Autre', 'name_en' => 'TFT Other', 'name_ar' => 'TFT أخرى', 'sort_order' => 30],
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
