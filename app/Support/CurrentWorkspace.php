<?php

namespace App\Support;

use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Holds the workspace and membership resolved for the current request.
 */
class CurrentWorkspace
{
    private ?Workspace $workspace = null;

    private ?Membership $membership = null;

    /** @var array<int, list<string>> */
    private array $grants = [];

    public function set(Workspace $workspace, ?Membership $membership = null): void
    {
        $this->workspace = $workspace;
        $this->membership = $membership;
        $this->grants = [];

        setPermissionsTeamId($workspace->id);
    }

    public function clear(): void
    {
        $this->workspace = null;
        $this->membership = null;
        $this->grants = [];

        setPermissionsTeamId(null);
    }

    /**
     * The permissions the user holds in the current workspace through roles or direct grants, read once per request.
     *
     * One query limited to this user and workspace answers it. The package's own check loads every role of every workspace first.
     *
     * @return list<string>
     */
    public function grantedTo(User $user): array
    {
        if ($this->workspace === null) {
            return [];
        }

        $workspaceId = $this->workspace->id;

        return $this->grants[$user->id] ??= DB::table('permissions')
            ->where('guard_name', 'web')
            ->where(fn (Builder $query) => $query
                ->whereIn('id', DB::table('role_has_permissions')
                    ->join('model_has_roles', 'model_has_roles.role_id', '=', 'role_has_permissions.role_id')
                    ->where('model_has_roles.model_type', $user->getMorphClass())
                    ->where('model_has_roles.model_id', $user->id)
                    ->where('model_has_roles.workspace_id', $workspaceId)
                    ->select('role_has_permissions.permission_id'))
                ->orWhereIn('id', DB::table('model_has_permissions')
                    ->where('model_type', $user->getMorphClass())
                    ->where('model_id', $user->id)
                    ->where('workspace_id', $workspaceId)
                    ->select('permission_id')))
            ->pluck('name')
            ->all();
    }

    /**
     * Read the permissions again on the next check, after a role or a grant changed.
     */
    public function forgetGrants(): void
    {
        $this->grants = [];
    }

    public function workspace(): ?Workspace
    {
        return $this->workspace;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    public function has(): bool
    {
        return $this->workspace !== null;
    }
}
