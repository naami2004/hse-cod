<?php

namespace App\Policies;

use App\Models\Cod;
use App\Models\CodStatus;
use App\Models\User;

/**
 * COD authorisation (architecture §7.3). The role matrix is server-side only.
 */
class CodPolicy
{
    public function view(User $user, Cod $cod): bool
    {
        return $user->canViewAllCods() || $cod->initiator_id === $user->getKey();
    }

    /**
     * Owner edit, only while the COD is still untouched by HSE (spec §8.2).
     * HSE roles use the workflow, comments, assignment and closure instead.
     */
    public function update(User $user, Cod $cod): bool
    {
        return $cod->initiator_id === $user->getKey()
            && $cod->status?->code === CodStatus::CODE_LANCE
            && ! $cod->signature()->exists();
    }

    public function comment(User $user, Cod $cod): bool
    {
        return $user->canViewAllCods();
    }

    public function transition(User $user, Cod $cod): bool
    {
        return $user->canViewAllCods();
    }

    public function assign(User $user, Cod $cod): bool
    {
        return $user->canViewAllCods();
    }

    public function export(User $user, Cod $cod): bool
    {
        return $user->canViewAllCods();
    }

    public function close(User $user, Cod $cod): bool
    {
        return $user->canViewAllCods();
    }
}
