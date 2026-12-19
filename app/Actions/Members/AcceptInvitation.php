<?php

namespace App\Actions\Members;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcceptInvitation
{
    public function findByToken(string $token): ?Membership
    {
        return Membership::query()
            ->where('invitation_token_hash', hash('sha256', $token))
            ->where('status', MembershipStatus::Invited)
            ->first();
    }

    /**
     * The signed-in user joins the workspace with the invited role, if the invitation is theirs and still valid.
     */
    public function handle(User $user, Membership $invitation): Membership
    {
        if ($invitation->status !== MembershipStatus::Invited || $invitation->invitationHasExpired()) {
            throw ValidationException::withMessages(['invitation' => __('members.invitation_expired')]);
        }

        if (Str::lower($user->email) !== $invitation->invited_email) {
            throw ValidationException::withMessages(['invitation' => __('members.invitation_other_email')]);
        }

        return DB::transaction(function () use ($user, $invitation): Membership {
            $existing = Membership::query()
                ->where('workspace_id', $invitation->workspace_id)
                ->where('user_id', $user->id)
                ->first();

            $membership = $existing ?? $invitation;

            $membership->fill([
                'user_id' => $user->id,
                'role' => $invitation->role,
                'status' => MembershipStatus::Active,
                'joined_at' => now(),
                'removed_at' => null,
                'invitation_token_hash' => null,
                'invitation_expires_at' => null,
            ])->save();

            if ($existing !== null) {
                $invitation->delete();
            }

            $membership->syncRoleAssignment();

            return $membership;
        });
    }
}
