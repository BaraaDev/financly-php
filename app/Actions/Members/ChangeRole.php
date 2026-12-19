<?php

namespace App\Actions\Members;

use App\Models\Membership;
use App\Support\WorkspaceRoles;
use Illuminate\Validation\ValidationException;

class ChangeRole
{
    /**
     * Give a member another default role. The owner's role only changes through ownership transfer.
     */
    public function handle(Membership $membership, string $role): Membership
    {
        $workspace = $membership->workspace;

        if ($workspace->owner_id === $membership->user_id) {
            throw ValidationException::withMessages(['role' => __('members.transfer_first')]);
        }

        if (! in_array($role, WorkspaceRoles::assignableRoles($workspace->type), true)) {
            throw ValidationException::withMessages(['role' => __('members.role_not_allowed')]);
        }

        $membership->update(['role' => $role]);
        $membership->syncRoleAssignment();

        return $membership;
    }
}
