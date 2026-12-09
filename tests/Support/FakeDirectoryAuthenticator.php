<?php

namespace Tests\Support;

use App\Services\Auth\DirectoryAuthenticator;
use App\Services\Auth\DirectoryIdentity;

/**
 * Directory seam fake: returns one fixed identity (or null) and records the
 * credentials it was called with, so a test can prove the directory was, or
 * was not, reached.
 */
final class FakeDirectoryAuthenticator implements DirectoryAuthenticator
{
    public ?string $lastUsername = null;

    public ?string $lastPassword = null;

    public int $calls = 0;

    public function __construct(private readonly ?DirectoryIdentity $identity) {}

    public function authenticate(string $username, string $password): ?DirectoryIdentity
    {
        $this->calls++;
        $this->lastUsername = $username;
        $this->lastPassword = $password;

        return $this->identity;
    }
}
