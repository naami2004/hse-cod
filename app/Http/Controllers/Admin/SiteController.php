<?php

namespace App\Http\Controllers\Admin;

use App\Models\Cod;
use App\Models\Location;
use App\Models\Site;

/**
 * The AUTRE fallback site is structural: deleting it would break free-text
 * locations (architecture §2.2).
 */
class SiteController extends ReferenceController
{
    protected function definition(): array
    {
        return [
            'model' => Site::class,
            'key' => 'sites',
            'route' => 'admin.sites',
            'table' => 'sites',
            'columns' => ['code', 'name_fr', 'name_en', 'name_ar', 'is_active'],
            'inUse' => fn (Site $site): bool => $site->code === Site::CODE_OTHER
                || Location::query()->where('site_id', $site->getKey())->exists()
                || Cod::query()->where('site_id', $site->getKey())->exists(),
        ];
    }
}
