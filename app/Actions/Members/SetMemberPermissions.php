<?php

namespace App\Actions\Members;

use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class SetMemberPermissions
{
    /**
     * Replace one member's individual adjustments: extra grants and removed permissions (FR-015).
     *
     * @param  list<string>  $grants
     * @param  list<string>  $denials
     */
    public function handle(Membership $membership, array $grants, array $denials): Membership
    {
        $workspace = $membership->workspace;
        $user = $membership->user;
        $known = WorkspaceRoles::permissionNames();

        if ($user === null || $workspace->owner_id === $user->id) {
            throw ValidationException::withMessages(['permissions' => __('members.owner_has_all')]);
        }

        $grants = array_values(array_intersect($known, $grants));
        $denials = array_values(array_intersect($known, $denials));

        DB::transaction(function () use ($membership, $workspace, $user, $grants, $denials): void {
            $previousTeam = getPermissionsTeamId();
            setPermissionsTeamId($workspace->id);

            $user->unsetRelation('permissions');
            $old = [
                'grants' => $user->getDirectPermissions()->pluck('name')->sort()->values()->all(),
                'denials' => $membership->denials()->pluck('permission')->sort()->values()->all(),
            ];

            $user->permissions()->sync(
                Permission::query()->where('guard_name', 'web')->whereIn('name', $grants)->pluck('id')
                    ->mapWithKeys(fn (int $id): array => [$id => ['workspace_id' => $workspace->id]])
                    ->all()
            );

            $membership->denials()->delete();
            foreach ($denials as $permission) {
                MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => $permission]);
            }

            setPermissionsTeamId($previousTeam);
            $user->unsetRelation('permissions')->unsetRelation('roles');
            $membership->unsetRelation('denials');

            $membership->recordAudit('permission_changed', $old, [
                'grants' => collect($grants)->sort()->values()->all(),
                'denials' => collect($denials)->sort()->values()->all(),
            ]);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        app(CurrentWorkspace::class)->forgetGrants();

        return $membership;
    }
}
