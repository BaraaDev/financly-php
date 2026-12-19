<?php

namespace App\Policies;

use App\Models\RecurringRule;
use App\Models\User;

class RecurringRulePolicy
{
    public function create(User $user): bool
    {
        return $user->can('transactions.add');
    }

    /**
     * Pausing, resuming and stopping a rule.
     */
    public function update(User $user, RecurringRule $rule): bool
    {
        return $user->can('transactions.edit') || ($rule->created_by === $user->id && $user->can('transactions.add'));
    }
}
