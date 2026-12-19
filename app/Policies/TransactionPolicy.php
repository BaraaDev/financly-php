<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('transactions.view');
    }

    public function view(User $user, Transaction $transaction): bool
    {
        return $user->can('transactions.view');
    }

    public function create(User $user): bool
    {
        return $user->can('transactions.add');
    }

    /**
     * Editors may correct any entry; members who may only record can correct the entries they created (FR-030).
     */
    public function update(User $user, Transaction $transaction): bool
    {
        return $user->can('transactions.edit') || $this->isOwnEntry($user, $transaction);
    }

    public function delete(User $user, Transaction $transaction): bool
    {
        return $user->can('transactions.delete') || $this->isOwnEntry($user, $transaction);
    }

    public function export(User $user): bool
    {
        return $user->can('transactions.view');
    }

    private function isOwnEntry(User $user, Transaction $transaction): bool
    {
        return $transaction->created_by === $user->id && $user->can('transactions.add');
    }
}
