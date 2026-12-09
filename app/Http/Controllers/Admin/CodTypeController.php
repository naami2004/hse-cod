<?php

namespace App\Http\Controllers\Admin;

use App\Models\Cod;
use App\Models\CodType;

class CodTypeController extends ReferenceController
{
    protected function definition(): array
    {
        return [
            'model' => CodType::class,
            'key' => 'cod_types',
            'route' => 'admin.cod-types',
            'table' => 'cod_types',
            'columns' => ['code', 'name_fr', 'name_en', 'name_ar', 'paper_case_code', 'is_active'],
            'extra' => [
                'paper_case_code' => ['nullable', 'string', 'max:50'],
            ],
            'inUse' => fn (CodType $type): bool => Cod::query()->where('cod_type_id', $type->getKey())->exists(),
        ];
    }
}
