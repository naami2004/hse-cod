<?php

namespace App\Exceptions;

/**
 * A period accepts three winners at most (spec §7.3).
 */
class WinnerLimitExceededException extends LaureateElectionException
{
    public function __construct()
    {
        parent::__construct('laureates.errors.limit');
    }
}
