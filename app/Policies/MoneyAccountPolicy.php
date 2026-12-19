<?php

namespace App\Policies;

use App\Models\MoneyAccount;
use App\Models\User;

class MoneyAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('accounts.view');
    }

    public function create(User $user): bool
    {
        return $user->can('accounts.add');
    }

    public function update(User $user, MoneyAccount $account): bool
    {
        return $user->can('accounts.edit');
    }

    /**
     * Archiving, restoring and deleting an account without history (FR-003).
     */
    public function archive(User $user, MoneyAccount $account): bool
    {
        return $user->can('accounts.delete');
    }

    public function delete(User $user, MoneyAccount $account): bool
    {
        return $user->can('accounts.delete');
    }
}
