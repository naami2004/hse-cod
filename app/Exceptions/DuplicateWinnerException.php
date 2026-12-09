<?php

namespace App\Exceptions;

/**
 * The same COD cannot be elected twice in one period.
 */
class DuplicateWinnerException extends LaureateElectionException
{
    public function __construct()
    {
        parent::__construct('laureates.errors.duplicate');
    }
}
