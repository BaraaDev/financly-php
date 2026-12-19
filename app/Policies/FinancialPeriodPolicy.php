<?php

namespace App\Policies;

use App\Models\FinancialPeriod;
use App\Models\User;

class FinancialPeriodPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('periods.view');
    }

    /**
     * Closing and reopening both need "periods.approve" (FR-033).
     */
    public function change(User $user, FinancialPeriod $period): bool
    {
        return $user->can('periods.approve');
    }
}
