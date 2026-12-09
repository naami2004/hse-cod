<?php

namespace App\Http\Controllers\Admin;

use App\Models\Cod;
use App\Models\Location;

class LocationController extends ReferenceController
{
    protected function definition(): array
    {
        return [
            'model' => Location::class,
            'key' => 'locations',
            'route' => 'admin.locations',
            'table' => 'locations',
            'code_max' => 60,
            'columns' => ['code', 'name_fr', 'site_id', 'is_active'],
            'with' => ['site'],
            'extra' => [
                'site_id' => ['required', 'integer', 'exists:sites,id'],
            ],
            'inUse' => fn (Location $location): bool => Cod::query()->where('location_id', $location->getKey())->exists(),
        ];
    }
}
