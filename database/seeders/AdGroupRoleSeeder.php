<?php

namespace Database\Seeders;

use App\Models\AdGroupRole;
use Illuminate\Database\Seeder;

/**
 * AD group to application role mapping (specification §4.3).
 *
 * The three group DNs are the example values shipped with the portable
 * build; administrators replace them with their own directory DNs. The
 * first release stored bare CN names; those rows are removed on every run so
 * the table holds one row per authoritative group. Any other mapping an
 * administrator added is kept.
 */
class AdGroupRoleSeeder extends Seeder
{
    public const DN_USERS = 'CN=HSE_App_Users,DC=example,DC=local';

    public const DN_INSPECTORS = 'CN=HSE_App_Inspectors,DC=example,DC=local';

    public const DN_ADMINS = 'CN=HSE_App_Admins,DC=example,DC=local';

    /**
     * Bare CN rows written by the first release; deleted before the upsert.
     *
     * @var list<string>
     */
    public const LEGACY_GROUPS = ['hse_app_users', 'hse_app_inspectors', 'hse_app_admins'];

    /**
     * @var list<array{ad_group_dn_or_name: string, role: string, priority: int}>
     */
    public const AD_GROUP_ROLES = [
        ['ad_group_dn_or_name' => self::DN_USERS, 'role' => 'user', 'priority' => 1],
        ['ad_group_dn_or_name' => self::DN_INSPECTORS, 'role' => 'hse_inspector', 'priority' => 2],
        ['ad_group_dn_or_name' => self::DN_ADMINS, 'role' => 'admin', 'priority' => 3],
    ];

    public function run(): void
    {
        AdGroupRole::query()->whereIn('ad_group_dn_or_name', self::LEGACY_GROUPS)->delete();

        foreach (self::AD_GROUP_ROLES as $mapping) {
            AdGroupRole::updateOrCreate(
                ['ad_group_dn_or_name' => $mapping['ad_group_dn_or_name']],
                $mapping
            );
        }
    }
}
