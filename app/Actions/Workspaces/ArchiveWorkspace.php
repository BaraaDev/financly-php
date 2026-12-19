<?php

namespace App\Actions\Workspaces;

use App\Models\Workspace;

class ArchiveWorkspace
{
    /**
     * Archived workspaces become read-only and leave the switcher unless "show archived" is on.
     */
    public function handle(Workspace $workspace): Workspace
    {
        $workspace->update(['archived_at' => now()]);

        return $workspace;
    }
}
