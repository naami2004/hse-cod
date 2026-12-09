<?php

namespace App\Http\Requests;

/**
 * Owner edit of a COD still at `lance` (spec §8.2). Reuses the creation rules
 * but never treats the author as anonymous: identity fields stay mandatory and
 * the captcha/honeypot rules do not apply.
 */
final class UpdateCodRequest extends StoreCodRequest
{
    public function isAnonymous(): bool
    {
        return false;
    }
}
