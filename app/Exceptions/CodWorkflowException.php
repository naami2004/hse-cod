<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A business rule refused the operation (spec §8.3, architecture §4.3).
 *
 * The message is a translation key: controllers show it to the user, the
 * technical detail stays out of the HTTP response.
 */
class CodWorkflowException extends RuntimeException
{
    public function __construct(public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
