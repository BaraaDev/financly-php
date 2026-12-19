<?php

namespace App\Actions\Parties;

use App\Models\Party;

class ArchiveParty
{
    /**
     * Parties are archived, never deleted, so their history stays intact (FR-026).
     */
    public function handle(Party $party): Party
    {
        $party->update(['archived_at' => now()]);

        return $party;
    }

    public function restore(Party $party): Party
    {
        $party->update(['archived_at' => null]);

        return $party;
    }
}
