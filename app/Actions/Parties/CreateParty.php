<?php

namespace App\Actions\Parties;

use App\Models\Party;
use App\Models\Workspace;

class CreateParty
{
    /**
     * @param  array{kind: string, name: string, roles: list<string>, phone?: ?string, email?: ?string, notes?: ?string}  $data
     */
    public function handle(Workspace $workspace, array $data): Party
    {
        return Party::create([...$data, 'workspace_id' => $workspace->id]);
    }
}
