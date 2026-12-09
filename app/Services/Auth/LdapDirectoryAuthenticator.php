<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Log;
use LdapRecord\LdapRecordException;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;

/**
 * LdapRecord implementation of the directory seam (spec §4.2).
 *
 * Flow: search the account by sAMAccountName, bind with its DN, then read the
 * recursive group membership. Any directory error is logged and reported as a
 * failed authentication, never as a 500.
 */
class LdapDirectoryAuthenticator implements DirectoryAuthenticator
{
    public function __construct(private readonly LdapIdentityMapper $mapper) {}

    public function authenticate(string $username, string $password): ?DirectoryIdentity
    {
        if ($username === '' || $password === '') {
            return null;
        }

        try {
            $account = LdapUser::query()
                ->where('samaccountname', '=', $username)
                ->first();

            if ($account === null) {
                return null;
            }

            if (! $account->getConnection()->auth()->attempt($account->getDn(), $password)) {
                return null;
            }

            return $this->mapper->identity($account, $username);
        } catch (LdapRecordException $e) {
            Log::warning('LDAP authentication failed', [
                'username' => $username,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
