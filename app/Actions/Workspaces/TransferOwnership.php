<?php

namespace App\Actions\Workspaces;

use App\Models\Membership;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransferOwnership
{
    /**
     * Hand the workspace to another active member; the previous owner keeps a business manager or family member role.
     */
    public function handle(Workspace $workspace, Membership $newOwner): Workspace
    {
        if ($newOwner->workspace_id !== $workspace->id || ! $newOwner->isActive() || $newOwner->user_id === null) {
            throw new InvalidArgumentException('The new owner must be an active member of the workspace.');
        }

        return DB::transaction(function () use ($workspace, $newOwner): Workspace {
            $previousOwner = $workspace->owner->activeMembershipIn($workspace);

            $workspace->update(['owner_id' => $newOwner->user_id]);

            $newOwner->update(['role' => $workspace->type->ownerRole()]);
            $newOwner->syncRoleAssignment();

            if ($previousOwner !== null) {
                $previousOwner->update(['role' => $workspace->type->value === 'business' ? 'business_manager' : 'family_member']);
                $previousOwner->syncRoleAssignment();
            }

            return $workspace->refresh();
        });
    }
}
