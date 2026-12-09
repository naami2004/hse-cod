<?php

namespace App\Services\Auth;

/**
 * Directory identity returned by DirectoryAuthenticator: display data only,
 * plus the group list used to resolve the application role.
 */
final readonly class DirectoryIdentity
{
    /**
     * @param  list<string>  $groups  Group DNs and/or CN names.
     */
    public function __construct(
        public string $guid,
        public string $username,
        public string $displayName,
        public ?string $email = null,
        public ?string $department = null,
        public ?string $service = null,
        public array $groups = [],
        public ?string $dn = null,
    ) {}
}
