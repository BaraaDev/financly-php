<?php

namespace App\Support;

use App\Enums\WorkspaceType;
use App\Models\Workspace;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Default roles and permissions per workspace type (contracts/permissions-matrix.md).
 */
class WorkspaceRoles
{
    /** @var list<string> */
    public const AREAS = ['workspace', 'members', 'parties', 'currencies', 'ledger', 'periods', 'audit', 'accounts', 'transactions', 'debts'];

    /** @var list<string> */
    public const ACTIONS = ['view', 'add', 'edit', 'delete', 'approve'];

    /**
     * Every permission name in the form "{area}.{action}".
     *
     * @return list<string>
     */
    public static function permissionNames(): array
    {
        $names = [];

        foreach (self::AREAS as $area) {
            foreach (self::ACTIONS as $action) {
                $names[] = "{$area}.{$action}";
            }
        }

        return $names;
    }

    /**
     * Role name => permissions, for one workspace type.
     *
     * @return array<string, list<string>>
     */
    public static function matrix(WorkspaceType $type): array
    {
        $roles = match ($type) {
            WorkspaceType::Personal => [
                'owner' => ['*' => ['*']],
            ],
            WorkspaceType::Family => [
                'family_manager' => ['*' => ['*']],
                'family_member' => [
                    'workspace' => ['view'], 'members' => ['view'],
                    'parties' => ['view', 'add', 'edit'], 'currencies' => ['view'],
                    'accounts' => ['view'], 'transactions' => ['view', 'add'], 'debts' => ['view', 'add'],
                ],
                'read_only' => [
                    'workspace' => ['view'], 'members' => ['view'],
                    'parties' => ['view'], 'currencies' => ['view'],
                    'accounts' => ['view'], 'transactions' => ['view'], 'debts' => ['view'],
                ],
            ],
            WorkspaceType::Business => [
                'business_owner' => ['*' => ['*']],
                'business_manager' => [
                    'workspace' => ['view', 'edit'], 'members' => ['view', 'add', 'edit'],
                    'parties' => ['*'], 'currencies' => ['view', 'add', 'edit'],
                    'ledger' => ['view'], 'periods' => ['view'], 'audit' => ['view'],
                    'accounts' => ['*'], 'transactions' => ['*'], 'debts' => ['*'],
                ],
                'accountant' => [
                    'workspace' => ['view'], 'members' => ['view'],
                    'parties' => ['view', 'add', 'edit'], 'currencies' => ['view', 'add', 'edit'],
                    'ledger' => ['view', 'add', 'approve'], 'periods' => ['view', 'approve'],
                    'audit' => ['view'], 'accounts' => ['*'], 'transactions' => ['*'], 'debts' => ['*'],
                ],
                'sales_staff' => [
                    'workspace' => ['view'], 'parties' => ['view', 'add', 'edit'], 'currencies' => ['view'],
                    'accounts' => ['view'], 'transactions' => ['view'], 'debts' => ['view', 'add'],
                ],
                'purchasing_staff' => [
                    'workspace' => ['view'], 'parties' => ['view', 'add', 'edit'], 'currencies' => ['view'],
                    'accounts' => ['view'], 'transactions' => ['view'], 'debts' => ['view', 'add'],
                ],
                'inventory_officer' => [
                    'workspace' => ['view'], 'parties' => ['view'], 'currencies' => ['view'],
                ],
                'read_only' => [
                    'workspace' => ['view'], 'parties' => ['view'], 'currencies' => ['view'],
                    'accounts' => ['view'], 'transactions' => ['view'], 'debts' => ['view'],
                ],
            ],
        };

        return array_map(self::expand(...), $roles);
    }

    /**
     * Roles that can be given through invitations or role changes.
     *
     * @return list<string>
     */
    public static function assignableRoles(WorkspaceType $type): array
    {
        return array_values(array_diff(array_keys(self::matrix($type)), [$type->ownerRole()]));
    }

    public static function ensurePermissionsExist(): void
    {
        self::permissionIds();
    }

    /**
     * Create the default roles of the workspace inside its own team.
     *
     * Roles and their permissions are written directly. The package's own helpers reload every role of every
     * workspace after each change, which takes longer with each workspace that exists.
     */
    public static function createFor(Workspace $workspace): void
    {
        $permissionIds = self::permissionIds();

        foreach (self::matrix($workspace->type) as $roleName => $permissions) {
            $role = Role::query()->firstOrCreate(['workspace_id' => $workspace->id, 'name' => $roleName, 'guard_name' => 'web']);
            $role->permissions()->sync(array_map(fn (string $name): int => $permissionIds[$name], $permissions));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Permission name => id, creating the permissions that do not exist yet.
     *
     * @return array<string, int>
     */
    private static function permissionIds(): array
    {
        $names = self::permissionNames();
        $ids = Permission::query()->where('guard_name', 'web')->whereIn('name', $names)->pluck('id', 'name')->all();

        foreach (array_diff($names, array_keys($ids)) as $name) {
            $ids[$name] = Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web'])->id;
        }

        return $ids;
    }

    /**
     * Re-apply the default roles of every workspace, for example after new areas are added. Safe to repeat.
     */
    public static function syncAll(): void
    {
        Workspace::query()->each(fn (Workspace $workspace) => self::createFor($workspace));
    }

    /**
     * @param  array<string, list<string>>  $grants
     * @return list<string>
     */
    private static function expand(array $grants): array
    {
        $names = [];

        foreach ($grants as $area => $actions) {
            $areas = $area === '*' ? self::AREAS : [$area];
            $allowed = $actions === ['*'] ? self::ACTIONS : $actions;

            foreach ($areas as $oneArea) {
                foreach ($allowed as $action) {
                    $names[] = "{$oneArea}.{$action}";
                }
            }
        }

        return $names;
    }
}
