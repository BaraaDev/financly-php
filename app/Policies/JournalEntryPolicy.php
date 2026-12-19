<?php

namespace App\Policies;

use App\Models\JournalEntry;
use App\Models\User;

class JournalEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('ledger.view');
    }

    public function create(User $user): bool
    {
        return $user->can('ledger.add');
    }

    /**
     * Reversing is the only correction; entries are never edited or deleted (FR-031).
     */
    public function reverse(User $user, JournalEntry $entry): bool
    {
        return $user->can('ledger.approve');
    }
}
