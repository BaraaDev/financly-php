<?php

namespace App\Actions\Members;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveMember
{
    /**
     * Remove a member (or let them leave). Their access ends on the next request; their history stays (FR-017, FR-018).
     */
    public function handle(Membership $membership): Membership
    {
        if ($membership->workspace->owner_id === $membership->user_id) {
            throw ValidationException::withMessages(['membership' => __('members.transfer_first')]);
        }

        return DB::transaction(function () use ($membership): Membership {
            $membership->update([
                'status' => MembershipStatus::Removed,
                'removed_at' => now(),
            ]);

            $membership->syncRoleAssignment();

            if ($membership->user !== null) {
                $previousTeam = getPermissionsTeamId();
                setPermissionsTeamId($membership->workspace_id);
                $membership->user->syncPermissions([]);
                setPermissionsTeamId($previousTeam);
            }

            $membership->denials()->delete();

            return $membership;
        });
    }
}
