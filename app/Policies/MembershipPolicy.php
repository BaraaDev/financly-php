<?php

namespace App\Policies;

use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;

class MembershipPolicy
{
    public function viewAny(User $user, Workspace $workspace): bool
    {
        return $workspace->type->acceptsMembers() && $this->inCurrent($workspace) && $user->can('members.view');
    }

    public function invite(User $user, Workspace $workspace): bool
    {
        return $workspace->type->acceptsMembers() && $this->inCurrent($workspace) && $user->can('members.add');
    }

    /**
     * Changing a role or individual permissions; the owner's access is never edited this way.
     */
    public function update(User $user, Membership $membership): bool
    {
        return $this->inCurrent($membership->workspace)
            && $membership->workspace->owner_id !== $membership->user_id
            && $user->can('members.edit');
    }

    public function delete(User $user, Membership $membership): bool
    {
        if ($membership->workspace->owner_id === $membership->user_id) {
            return false;
        }

        return $membership->user_id === $user->id
            || ($this->inCurrent($membership->workspace) && $user->can('members.delete'));
    }

    private function inCurrent(Workspace $workspace): bool
    {
        return app(CurrentWorkspace::class)->workspace()?->is($workspace) ?? false;
    }
}
