<?php

namespace App\Exceptions;

/**
 * Only CODs closed inside the period may be elected.
 */
class IneligibleCodException extends LaureateElectionException
{
    public function __construct(string $translationKey = 'laureates.errors.ineligible')
    {
        parent::__construct($translationKey);
    }
}
