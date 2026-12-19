<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('transactions.view');
    }

    public function create(User $user): bool
    {
        return $user->can('transactions.edit');
    }

    public function update(User $user, Category $category): bool
    {
        return $user->can('transactions.edit');
    }

    public function archive(User $user, Category $category): bool
    {
        return $user->can('transactions.edit');
    }
}
