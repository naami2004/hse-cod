<?php

namespace App\Services\Auth;

use LdapRecord\Models\ActiveDirectory\User as LdapUser;

/**
 * Map an LdapRecord account to the directory identity used by the password
 * path. One mapper keeps every caller reading the same attributes and the
 * same recursive group list.
 */
class LdapIdentityMapper
{
    public function identity(LdapUser $account, string $fallbackUsername): DirectoryIdentity
    {
        return new DirectoryIdentity(
            guid: (string) $account->getConvertedGuid(),
            username: mb_strtolower((string) ($account->getFirstAttribute('samaccountname') ?: $fallbackUsername)),
            displayName: (string) ($account->getFirstAttribute('displayname') ?: $fallbackUsername),
            email: $account->getFirstAttribute('mail') ?: null,
            department: $account->getFirstAttribute('department') ?: null,
            service: $account->getFirstAttribute('division') ?: null,
            groups: $this->recursiveGroups($account),
            dn: $account->getDn(),
        );
    }

    /**
     * Group DNs and CN names, so the role resolver accepts either form.
     *
     * @return list<string>
     */
    public function recursiveGroups(LdapUser $account): array
    {
        $groups = $account->groups()->recursive()->get()->map(function ($group): array {
            return array_filter([
                $group->getDn(),
                $group->getFirstAttribute('cn'),
            ]);
        })->flatten()->all();

        return array_values(array_unique(array_filter($groups, static fn (mixed $group): bool => is_string($group) && $group !== '')));
    }
}
