<?php

namespace App\Services\Auth;

/**
 * Authentication seam towards Active Directory. Bound in AppServiceProvider so
 * tests can replace it with a fake without a directory.
 */
interface DirectoryAuthenticator
{
    /**
     * @return DirectoryIdentity|null null when the bind fails (bad credentials).
     */
    public function authenticate(string $username, string $password): ?DirectoryIdentity;
}
