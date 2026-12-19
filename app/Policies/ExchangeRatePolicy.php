<?php

namespace App\Policies;

use App\Models\User;

class ExchangeRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('currencies.view');
    }

    public function create(User $user): bool
    {
        return $user->can('currencies.add');
    }

    /**
     * Correcting an existing day's rate. Posted entries keep their own copy of the rate (FR-022).
     */
    public function update(User $user): bool
    {
        return $user->can('currencies.edit');
    }
}
