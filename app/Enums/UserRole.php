<?php

namespace App\Enums;

/**
 * Application roles. The stored value is the contract value from
 * architecture §7.1; the AD group mapping lives in `ad_group_roles`.
 */
enum UserRole: string
{
    case User = 'user';
    case HseInspector = 'hse_inspector';
    case Admin = 'admin';

    /**
     * Higher wins when a user belongs to several mapped AD groups.
     */
    public function priority(): int
    {
        return match ($this) {
            self::Admin => 3,
            self::HseInspector => 2,
            self::User => 1,
        };
    }

    /**
     * @param  iterable<int, string|self>  $roles
     */
    public static function highest(iterable $roles): ?self
    {
        $best = null;

        foreach ($roles as $role) {
            $candidate = $role instanceof self ? $role : self::tryFrom($role);

            if ($candidate instanceof self && ($best === null || $candidate->priority() > $best->priority())) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * Roles allowed to see every COD (architecture §7.2).
     */
    public function canViewAllCods(): bool
    {
        return $this !== self::User;
    }
}
