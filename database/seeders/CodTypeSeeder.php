<?php

namespace Database\Seeders;

use App\Models\CodType;
use Illuminate\Database\Seeder;

/**
 * Exact reference data from the specification §9.4. Idempotent: keyed on `code`.
 * `paper_case_code` maps the four check boxes of the paper form (spec §5.2).
 */
class CodTypeSeeder extends Seeder
{
    /**
     * @var list<array{code: string, name_fr: string, name_en: string, name_ar: string, paper_case_code: string|null, sort_order: int}>
     */
    public const COD_TYPES = [
        ['code' => 'anomalie', 'name_fr' => 'Anomalie', 'name_en' => 'Anomaly', 'name_ar' => 'خلل أو خطأ', 'paper_case_code' => 'anomalie', 'sort_order' => 1],
        ['code' => 'comportement_dangereux', 'name_fr' => 'Comportement dangereux', 'name_en' => 'Dangerous behavior', 'name_ar' => 'سلوك خطير', 'paper_case_code' => null, 'sort_order' => 2],
        ['code' => 'comportement_positif', 'name_fr' => 'Comportement positif', 'name_en' => 'Positive behavior', 'name_ar' => 'سلوك إيجابي', 'paper_case_code' => 'bon_comportement', 'sort_order' => 3],
        ['code' => 'situation_dangereuse', 'name_fr' => 'Situation dangereuse', 'name_en' => 'Dangerous situation', 'name_ar' => 'وضع خطير', 'paper_case_code' => null, 'sort_order' => 4],
        ['code' => 'situation_a_risque', 'name_fr' => 'Situation à risque', 'name_en' => 'Risk situation', 'name_ar' => 'وضع محفوف بالمخاطر', 'paper_case_code' => 'situation_a_risque', 'sort_order' => 5],
        ['code' => 'fuite_pollution', 'name_fr' => 'Fuite ou pollution', 'name_en' => 'Leak or pollution', 'name_ar' => 'تسرب أو تلوث', 'paper_case_code' => 'fuite_pollution', 'sort_order' => 6],
        ['code' => 'recommandation', 'name_fr' => 'Recommandation', 'name_en' => 'Recommendation', 'name_ar' => 'توصية', 'paper_case_code' => null, 'sort_order' => 7],
    ];

    public function run(): void
    {
        foreach (self::COD_TYPES as $type) {
            CodType::updateOrCreate(['code' => $type['code']], $type + ['is_active' => true]);
        }
    }
}
