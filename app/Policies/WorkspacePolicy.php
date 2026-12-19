<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;

class WorkspacePolicy
{
    /**
     * Active members can open the workspace.
     */
    public function view(User $user, Workspace $workspace): bool
    {
        return $user->activeMembershipIn($workspace) !== null;
    }

    /**
     * Any signed-in user can create family and business workspaces.
     */
    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    /**
     * Renaming needs "workspace.edit" inside this workspace.
     */
    public function update(User $user, Workspace $workspace): bool
    {
        return $this->isCurrent($workspace) && $user->can('workspace.edit');
    }

    /**
     * Only the owner archives a workspace or hands it to someone else (FR-012, FR-018).
     */
    public function archive(User $user, Workspace $workspace): bool
    {
        return $workspace->isOwnedBy($user);
    }

    public function transferOwnership(User $user, Workspace $workspace): bool
    {
        return $workspace->isOwnedBy($user) && $workspace->type->acceptsMembers();
    }

    private function isCurrent(Workspace $workspace): bool
    {
        return app(CurrentWorkspace::class)->workspace()?->is($workspace) ?? false;
    }
}
