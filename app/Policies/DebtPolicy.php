<?php

namespace App\Policies;

use App\Models\Debt;
use App\Models\User;

class DebtPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('debts.view');
    }

    public function view(User $user, Debt $debt): bool
    {
        return $user->can('debts.view');
    }

    public function create(User $user): bool
    {
        return $user->can('debts.add');
    }

    /**
     * Editors may change any debt; members who may only record can change the debts they created (specs/007 research R10).
     */
    public function update(User $user, Debt $debt): bool
    {
        return $user->can('debts.edit') || $this->isOwnEntry($user, $debt);
    }

    /**
     * Payments, follow-ups, rescheduling, forgiveness and settlement.
     */
    public function pay(User $user, Debt $debt): bool
    {
        return ! $debt->isClosed() && $this->update($user, $debt);
    }

    public function writeOff(User $user, Debt $debt): bool
    {
        return ! $debt->isClosed() && ($user->can('debts.delete') || $this->isOwnEntry($user, $debt));
    }

    public function delete(User $user, Debt $debt): bool
    {
        return $user->can('debts.delete') || $this->isOwnEntry($user, $debt);
    }

    private function isOwnEntry(User $user, Debt $debt): bool
    {
        return $debt->created_by === $user->id && $user->can('debts.add');
    }
}
