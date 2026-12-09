<?php

namespace Database\Seeders;

use App\Models\Department;
use Illuminate\Database\Seeder;

/**
 * Exact reference data from the specification §9.2. Idempotent: keyed on `code`.
 */
class DepartmentSeeder extends Seeder
{
    /**
     * @var list<array{code: string, name_fr: string, name_en: string, name_ar: string, sort_order: int}>
     */
    public const DEPARTMENTS = [
        ['code' => 'ADM', 'name_fr' => 'ADM', 'name_en' => 'ADM', 'name_ar' => 'ADM', 'sort_order' => 1],
        ['code' => 'GIS', 'name_fr' => 'GIS', 'name_en' => 'GIS', 'name_ar' => 'GIS', 'sort_order' => 2],
        ['code' => 'RHU', 'name_fr' => 'RHU', 'name_en' => 'RHU', 'name_ar' => 'RHU', 'sort_order' => 3],
        ['code' => 'DAC', 'name_fr' => 'DAC', 'name_en' => 'DAC', 'name_ar' => 'DAC', 'sort_order' => 4],
        ['code' => 'FIN', 'name_fr' => 'FIN', 'name_en' => 'FIN', 'name_ar' => 'FIN', 'sort_order' => 5],
        ['code' => 'ITC', 'name_fr' => 'ITC', 'name_en' => 'ITC', 'name_ar' => 'ITC', 'sort_order' => 6],
        ['code' => 'DIR', 'name_fr' => 'DIR', 'name_en' => 'DIR', 'name_ar' => 'DIR', 'sort_order' => 7],
        ['code' => 'HSE', 'name_fr' => 'HSE', 'name_en' => 'HSE', 'name_ar' => 'HSE', 'sort_order' => 8],
        ['code' => 'XP', 'name_fr' => 'XP', 'name_en' => 'XP', 'name_ar' => 'XP', 'sort_order' => 9],
        ['code' => 'EP', 'name_fr' => 'EP', 'name_en' => 'EP', 'name_ar' => 'EP', 'sort_order' => 10],
        ['code' => 'MN', 'name_fr' => 'MN', 'name_en' => 'MN', 'name_ar' => 'MN', 'sort_order' => 11],
        ['code' => 'TN', 'name_fr' => 'TN', 'name_en' => 'TN', 'name_ar' => 'TN', 'sort_order' => 12],
        ['code' => 'LOG', 'name_fr' => 'LOG', 'name_en' => 'LOG', 'name_ar' => 'LOG', 'sort_order' => 13],
        ['code' => 'PROJECT', 'name_fr' => 'Projet', 'name_en' => 'Project', 'name_ar' => 'Project', 'sort_order' => 14],
        ['code' => 'CATERING', 'name_fr' => 'Catering', 'name_en' => 'Catering', 'name_ar' => 'التموين', 'sort_order' => 15],
        ['code' => 'AUTRE', 'name_fr' => 'Autre', 'name_en' => 'Other', 'name_ar' => 'أخرى', 'sort_order' => 16],
    ];

    public function run(): void
    {
        foreach (self::DEPARTMENTS as $department) {
            Department::updateOrCreate(['code' => $department['code']], $department + ['is_active' => true]);
        }
    }
}
