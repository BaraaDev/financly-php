<?php

namespace App\Livewire\Members;

use App\Actions\Members\ChangeRole;
use App\Actions\Members\InviteMember;
use App\Actions\Members\RemoveMember;
use App\Actions\Members\SetMemberPermissions;
use App\Enums\MembershipStatus;
use App\Models\Membership;
use App\Models\Workspace;
use App\Support\WorkspaceRoles;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Members, invitations, roles and per-member permissions (artboard 25, FR-013 to FR-018).
 */
class Index extends Component
{
    public Workspace $workspace;

    public string $inviteEmail = '';

    public string $inviteRole = 'read_only';

    public ?int $editingId = null;

    /** @var array<string, array<string, bool>> area => action => checked */
    public array $checked = [];

    public function mount(): void
    {
        $this->authorize('viewAny', [Membership::class, $this->workspace]);
    }

    public function invite(InviteMember $invite): void
    {
        $this->authorize('invite', [Membership::class, $this->workspace]);
        $this->validate(['inviteEmail' => ['required', 'email', 'max:255'], 'inviteRole' => ['required', 'string']]);

        try {
            $invite->handle($this->workspace, Auth::user(), $this->inviteEmail, $this->inviteRole);
        } catch (ValidationException $exception) {
            $this->addError('inviteEmail', collect($exception->errors())->flatten()->first());

            return;
        }

        $this->reset('inviteEmail');
        $this->dispatch('close-dialog');
        $this->dispatch('toast', message: __('members.invited'));
    }

    public function resend(int $membershipId, InviteMember $invite): void
    {
        $this->authorize('invite', [Membership::class, $this->workspace]);
        $invitation = $this->membership($membershipId);

        $invite->handle($this->workspace, Auth::user(), $invitation->invited_email, $invitation->role);
        $this->dispatch('toast', message: __('members.invitation_resent'));
    }

    public function cancel(int $membershipId, InviteMember $invite): void
    {
        $this->authorize('invite', [Membership::class, $this->workspace]);
        $invite->cancel($this->membership($membershipId));
    }

    public function changeRole(int $membershipId, string $role, ChangeRole $changeRole): void
    {
        $membership = $this->membership($membershipId);
        $this->authorize('update', $membership);

        $changeRole->handle($membership, $role);
        $this->dispatch('toast', message: __('members.role_changed'));
    }

    public function remove(int $membershipId, RemoveMember $removeMember): void
    {
        $membership = $this->membership($membershipId);
        $this->authorize('delete', $membership);

        $removeMember->handle($membership);
        $this->editingId = null;
        $this->dispatch('toast', message: __('members.removed'));
    }

    public function editPermissions(int $membershipId): void
    {
        $membership = $this->membership($membershipId);
        $this->authorize('update', $membership);

        $effective = $this->effectivePermissions($membership);
        $this->editingId = $membership->id;
        $this->checked = [];

        foreach (WorkspaceRoles::AREAS as $area) {
            foreach (WorkspaceRoles::ACTIONS as $action) {
                $this->checked[$area][$action] = in_array("{$area}.{$action}", $effective, true);
            }
        }
    }

    public function savePermissions(SetMemberPermissions $setPermissions): void
    {
        $membership = $this->membership((int) $this->editingId);
        $this->authorize('update', $membership);

        $fromRole = WorkspaceRoles::matrix($this->workspace->type)[$membership->role] ?? [];
        $wanted = [];

        foreach ($this->checked as $area => $actions) {
            foreach ($actions as $action => $isChecked) {
                if ($isChecked) {
                    $wanted[] = "{$area}.{$action}";
                }
            }
        }

        $setPermissions->handle(
            $membership,
            grants: array_values(array_diff($wanted, $fromRole)),
            denials: array_values(array_diff($fromRole, $wanted)),
        );

        $this->editingId = null;
        $this->dispatch('toast', message: __('members.permissions_saved'));
    }

    /**
     * @return Collection<int, Membership>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->workspace->memberships()
            ->chaperone('workspace')
            ->with('user')
            ->where('status', MembershipStatus::Active)
            ->orderByRaw('user_id = ? desc', [$this->workspace->owner_id])
            ->orderBy('joined_at')
            ->get();
    }

    /**
     * @return Collection<int, Membership>
     */
    #[Computed]
    public function invitations(): Collection
    {
        return $this->workspace->memberships()->where('status', MembershipStatus::Invited)->latest()->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function roles(): array
    {
        return WorkspaceRoles::assignableRoles($this->workspace->type);
    }

    public function render(): View
    {
        return view('livewire.members.index', [
            'areas' => WorkspaceRoles::AREAS,
            'actions' => WorkspaceRoles::ACTIONS,
        ])->title(__('nav.members'));
    }

    private function membership(int $membershipId): Membership
    {
        return $this->workspace->memberships()->findOrFail($membershipId);
    }

    /**
     * @return list<string>
     */
    private function effectivePermissions(Membership $membership): array
    {
        $fromRole = WorkspaceRoles::matrix($this->workspace->type)[$membership->role] ?? [];

        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($this->workspace->id);
        $membership->user->unsetRelation('permissions');
        $direct = $membership->user->getDirectPermissions()->pluck('name')->all();
        setPermissionsTeamId($previousTeam);

        $denied = $membership->denials()->pluck('permission')->all();

        return array_values(array_diff(array_unique([...$fromRole, ...$direct]), $denied));
    }
}
