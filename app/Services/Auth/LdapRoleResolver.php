<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Models\AdGroupRole;

/**
 * Map AD groups (recursive `memberOf`) to an application role (spec §4.3).
 * The highest mapped role wins: admin > hse_inspector > user.
 *
 * Every stored mapping is indexed by its full normalised DN and by its first
 * RDN value (the CN), so a DN-keyed row matches a group returned either as a
 * full DN or as a bare CN.
 */
class LdapRoleResolver
{
    /** @var array<string, UserRole>|null */
    private ?array $map = null;

    /**
     * @param  list<string>  $groups  Group DNs and/or CN names, any case.
     */
    public function resolve(array $groups): ?UserRole
    {
        $roles = [];

        foreach ($groups as $group) {
            if (! is_string($group) || $group === '') {
                continue;
            }

            foreach ($this->candidateKeys($group) as $key) {
                if (isset($this->map()[$key])) {
                    $roles[] = $this->map()[$key];
                }
            }
        }

        return UserRole::highest($roles);
    }

    /**
     * @param  iterable<int, UserRole|string>  $roles
     */
    public function highestRole(iterable $roles): ?UserRole
    {
        return UserRole::highest($roles);
    }

    /**
     * Keys tried for a group entry: the full DN and its first RDN value,
     * both lowercase, so `cn=HSE_App_Admins,...` matches `hse_app_admins`.
     *
     * @return list<string>
     */
    private function candidateKeys(string $group): array
    {
        $full = AdGroupRole::normaliseGroup($group);

        $firstRdn = explode(',', $full)[0];
        $name = str_contains($firstRdn, '=') ? substr($firstRdn, strpos($firstRdn, '=') + 1) : $firstRdn;
        $name = trim($name);

        return array_values(array_unique(array_filter([$full, $name])));
    }

    /**
     * Both keys are registered for every stored row. When two rows share a key
     * (same CN in two OUs) the higher role wins, deterministically.
     *
     * @return array<string, UserRole>
     */
    private function map(): array
    {
        if ($this->map === null) {
            $this->map = [];

            foreach (AdGroupRole::query()->get() as $mapping) {
                $role = $mapping->role;

                foreach ($this->candidateKeys($mapping->ad_group_dn_or_name) as $key) {
                    $known = $this->map[$key] ?? null;

                    if ($known === null || $role->priority() > $known->priority()) {
                        $this->map[$key] = $role;
                    }
                }
            }
        }

        return $this->map;
    }
}
