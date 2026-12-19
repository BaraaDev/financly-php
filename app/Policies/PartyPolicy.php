<?php

namespace App\Policies;

use App\Models\Party;
use App\Models\User;

class PartyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('parties.view');
    }

    public function create(User $user): bool
    {
        return $user->can('parties.add');
    }

    public function update(User $user, Party $party): bool
    {
        return $user->can('parties.edit');
    }

    public function archive(User $user, Party $party): bool
    {
        return $user->can('parties.delete');
    }
}
