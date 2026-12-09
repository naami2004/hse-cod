<?php

namespace Database\Seeders;

use App\Models\CodStatus;
use Illuminate\Database\Seeder;

/**
 * Exact reference data from the specification §9.5. Idempotent: keyed on `code`.
 * Codes are fixed; only labels, colours and order are editable in Administration.
 */
class CodStatusSeeder extends Seeder
{
    /**
     * @var list<array{code: string, name_fr: string, name_en: string, name_ar: string, color: string, is_terminal: bool, sort_order: int}>
     */
    public const COD_STATUSES = [
        ['code' => 'lance', 'name_fr' => 'Lancé', 'name_en' => 'Launched', 'name_ar' => 'مُطلَق', 'color' => '#0d6efd', 'is_terminal' => false, 'sort_order' => 1],
        ['code' => 'en_cours', 'name_fr' => 'En cours de traitement', 'name_en' => 'In progress', 'name_ar' => 'قيد المعالجة', 'color' => '#fd7e14', 'is_terminal' => false, 'sort_order' => 2],
        ['code' => 'affectee', 'name_fr' => 'Affectée', 'name_en' => 'Assigned', 'name_ar' => 'مُعيَّنة', 'color' => '#6f42c1', 'is_terminal' => false, 'sort_order' => 3],
        ['code' => 'cloturee', 'name_fr' => 'Clôturée', 'name_en' => 'Closed', 'name_ar' => 'مُغلَقة', 'color' => '#198754', 'is_terminal' => true, 'sort_order' => 4],
        ['code' => 'annulee', 'name_fr' => 'Annulée', 'name_en' => 'Cancelled', 'name_ar' => 'مُلغاة', 'color' => '#dc3545', 'is_terminal' => true, 'sort_order' => 5],
    ];

    public function run(): void
    {
        foreach (self::COD_STATUSES as $status) {
            CodStatus::updateOrCreate(['code' => $status['code']], $status + ['is_active' => true]);
        }
    }
}
