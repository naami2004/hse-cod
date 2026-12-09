<?php

namespace App\Exceptions;

/**
 * The laureate period is closed: winners cannot change until an admin reopens it.
 */
class PeriodClosedException extends LaureateElectionException
{
    public function __construct(string $translationKey = 'laureates.errors.period_closed')
    {
        parent::__construct($translationKey, 'PERIOD_CLOSED', 409);
    }
}
