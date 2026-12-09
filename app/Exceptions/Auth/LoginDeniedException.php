<?php

namespace App\Exceptions\Auth;

use RuntimeException;

/**
 * Login refused. The controller shows one generic message; the reason stays in
 * the server log so the UI never reveals whether an account exists.
 */
class LoginDeniedException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Login denied: '.$reason);
    }

    public static function invalidCredentials(): self
    {
        return new self('invalid_credentials');
    }

    public static function inactive(): self
    {
        return new self('account_inactive');
    }

    public static function noRole(): self
    {
        return new self('no_mapped_role');
    }

    public static function conflict(): self
    {
        return new self('account_conflict');
    }
}
