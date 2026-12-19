<?php

namespace App\Actions\Members;

use App\Enums\MembershipStatus;
use App\Mail\WorkspaceInvitation;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\WorkspaceRoles;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InviteMember
{
    /**
     * Invite an email address with a role; sending again renews the link (FR-013).
     *
     * @return array{0: Membership, 1: string} the invitation and its plain token (only ever sent by email)
     */
    public function handle(Workspace $workspace, User $inviter, string $email, string $role): array
    {
        $email = Str::lower(trim($email));

        if (! $workspace->type->acceptsMembers()) {
            throw ValidationException::withMessages(['email' => __('members.personal_has_no_members')]);
        }

        if (! in_array($role, WorkspaceRoles::assignableRoles($workspace->type), true)) {
            throw ValidationException::withMessages(['role' => __('members.role_not_allowed')]);
        }

        $alreadyMember = $workspace->activeMemberships()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages(['email' => __('members.already_member')]);
        }

        $token = Str::random(48);

        $membership = Membership::query()->updateOrCreate(
            [
                'workspace_id' => $workspace->id,
                'invited_email' => $email,
                'status' => MembershipStatus::Invited,
            ],
            [
                'role' => $role,
                'invited_by' => $inviter->id,
                'invitation_token_hash' => hash('sha256', $token),
                'invitation_expires_at' => now()->addDays(7),
            ],
        );

        Mail::to($email)->queue(new WorkspaceInvitation($membership, $token, $inviter));

        return [$membership, $token];
    }

    public function cancel(Membership $invitation): void
    {
        if ($invitation->status === MembershipStatus::Invited) {
            $invitation->delete();
        }
    }
}
