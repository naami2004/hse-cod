<?php

namespace App\Services;

use Illuminate\Contracts\Session\Session;

/**
 * Simple arithmetic captcha for anonymous COD creation (spec §8.7).
 * No cloud service: the expected answer lives in the server-side session.
 */
final class AnonymousCaptcha
{
    public const SESSION_KEY = 'cod_captcha';

    /**
     * Issue a new challenge and return the question to display, e.g. "3 + 5".
     */
    public function issue(Session $session): string
    {
        $left = random_int(1, 9);
        $right = random_int(1, 9);

        $session->put(self::SESSION_KEY, $left + $right);

        return $left.' + '.$right;
    }

    public function check(Session $session, mixed $answer): bool
    {
        $expected = $session->get(self::SESSION_KEY);

        if ($expected === null || ! is_scalar($answer)) {
            return false;
        }

        return hash_equals((string) $expected, trim((string) $answer));
    }

    /**
     * A challenge is single use: forget it once a submission was accepted.
     */
    public function consume(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }
}
