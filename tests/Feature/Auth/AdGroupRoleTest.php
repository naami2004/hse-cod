<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\AdGroupRole;
use App\Services\Auth\LdapRoleResolver;
use Database\Seeders\AdGroupRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AD group mapping (Lot 1): the authoritative DNs are seeded, and a group
 * returned either as a full DN or as a bare CN resolves to the same role.
 */
class AdGroupRoleTest extends TestCase
{
    use RefreshDatabase;

    private const DN_USERS = 'CN=HSE_App_Users,OU=Installations,OU=Dep IT,OU=GTFT-SIEGE,DC=gtft,DC=dz';

    private const DN_INSPECTORS = 'CN=HSE_App_Inspectors,OU=Installations,OU=Dep IT,OU=GTFT-SIEGE,DC=gtft,DC=dz';

    private const DN_ADMINS = 'CN=HSE_App_Admins,OU=Installations,OU=Dep IT,OU=GTFT-SIEGE,DC=gtft,DC=dz';

    public function test_the_seeder_writes_exactly_the_three_authoritative_dns(): void
    {
        $this->seed(AdGroupRoleSeeder::class);

        $rows = AdGroupRole::query()
            ->orderBy('priority')
            ->get()
            ->map(static fn (AdGroupRole $mapping): array => [
                $mapping->ad_group_dn_or_name,
                $mapping->role->value,
                $mapping->priority,
            ])
            ->all();

        $this->assertSame([
            [self::DN_USERS, 'user', 1],
            [self::DN_INSPECTORS, 'hse_inspector', 2],
            [self::DN_ADMINS, 'admin', 3],
        ], $rows);
    }

    public function test_the_seeder_is_idempotent_and_keeps_administrator_mappings(): void
    {
        $custom = AdGroupRole::create([
            'ad_group_dn_or_name' => 'CN=Custom_Mapping,OU=Installations,DC=example,DC=local',
            'role' => UserRole::HseInspector,
            'priority' => 10,
        ]);

        foreach ([
            ['ad_group_dn_or_name' => 'hse_app_users', 'role' => 'user', 'priority' => 1],
            ['ad_group_dn_or_name' => 'hse_app_inspectors', 'role' => 'hse_inspector', 'priority' => 2],
            ['ad_group_dn_or_name' => 'hse_app_admins', 'role' => 'admin', 'priority' => 3],
        ] as $legacy) {
            AdGroupRole::updateOrCreate(
                ['ad_group_dn_or_name' => $legacy['ad_group_dn_or_name']],
                $legacy
            );
        }

        $this->seed(AdGroupRoleSeeder::class);
        $this->seed(AdGroupRoleSeeder::class);

        $this->assertFalse(AdGroupRole::query()
            ->whereIn('ad_group_dn_or_name', ['hse_app_users', 'hse_app_inspectors', 'hse_app_admins'])
            ->exists());

        $this->assertTrue(AdGroupRole::query()->whereKey($custom->getKey())->exists());
        $this->assertSame(4, AdGroupRole::query()->count());
    }

    public function test_the_resolver_matches_a_full_group_dn_case_insensitively(): void
    {
        $resolver = new LdapRoleResolver;

        $this->assertSame(UserRole::Admin, $resolver->resolve([self::DN_ADMINS]));
        $this->assertSame(UserRole::Admin, (new LdapRoleResolver)->resolve([mb_strtoupper(self::DN_ADMINS)]));
    }

    public function test_the_resolver_matches_a_cn_only_group_against_a_dn_keyed_row(): void
    {
        $resolver = new LdapRoleResolver;

        $this->assertSame(UserRole::User, $resolver->resolve(['HSE_App_Users']));
        $this->assertSame(UserRole::HseInspector, $resolver->resolve(['hse_app_inspectors']));
        $this->assertSame(UserRole::Admin, $resolver->resolve(['CN=HSE_App_Admins']));
    }

    public function test_the_highest_mapped_role_wins(): void
    {
        $resolver = new LdapRoleResolver;

        $this->assertSame(UserRole::HseInspector, $resolver->resolve([self::DN_USERS, self::DN_INSPECTORS]));
        $this->assertSame(UserRole::Admin, $resolver->resolve([self::DN_USERS, self::DN_INSPECTORS, self::DN_ADMINS]));
        $this->assertSame(UserRole::Admin, $resolver->resolve(['HSE_App_Users', 'HSE_App_Admins']));
    }

    public function test_a_legacy_cn_only_row_still_resolves(): void
    {
        // Until a human seeds the DN rows, production keeps the CN rows.
        AdGroupRole::query()->delete();
        AdGroupRole::create([
            'ad_group_dn_or_name' => 'hse_app_admins',
            'role' => UserRole::Admin,
            'priority' => 3,
        ]);

        $this->assertSame(UserRole::Admin, (new LdapRoleResolver)->resolve(['hse_app_admins']));
        $this->assertSame(UserRole::Admin, (new LdapRoleResolver)->resolve([self::DN_ADMINS]));
    }

    public function test_an_unmapped_group_returns_null(): void
    {
        $resolver = new LdapRoleResolver;

        $this->assertNull($resolver->resolve([]));
        $this->assertNull($resolver->resolve(['Domain Users', 'CN=Another_Group,DC=gtft,DC=dz']));
    }
}
