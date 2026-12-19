<?php

use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceRoles;
use Illuminate\Support\Facades\DB;

/**
 * Expectations copied from specs/004 contracts/permissions-matrix.md.
 */
dataset('accounts and transactions matrix', [
    ['family', 'family_member', ['accounts.view', 'transactions.view', 'transactions.add']],
    ['family', 'read_only', ['accounts.view', 'transactions.view']],
    ['business', 'business_manager', ['accounts.view', 'accounts.add', 'accounts.edit', 'accounts.delete', 'accounts.approve', 'transactions.view', 'transactions.add', 'transactions.edit', 'transactions.delete', 'transactions.approve']],
    ['business', 'accountant', ['accounts.view', 'accounts.add', 'accounts.edit', 'accounts.delete', 'accounts.approve', 'transactions.view', 'transactions.add', 'transactions.edit', 'transactions.delete', 'transactions.approve']],
    ['business', 'sales_staff', ['accounts.view', 'transactions.view']],
    ['business', 'purchasing_staff', ['accounts.view', 'transactions.view']],
    ['business', 'inventory_officer', []],
    ['business', 'read_only', ['accounts.view', 'transactions.view']],
]);

it('gives each default role exactly its accounts and transactions permissions', function (string $type, string $role, array $expected) {
    $workspace = Workspace::factory()->{$type}()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role($role)->create();
    app(CurrentWorkspace::class)->set($workspace, $membership->load('denials'));

    foreach (['accounts', 'transactions'] as $area) {
        foreach (WorkspaceRoles::ACTIONS as $action) {
            $permission = "{$area}.{$action}";
            expect($membership->user->can($permission))->toBe(in_array($permission, $expected, true), $permission);
        }
    }
})->with('accounts and transactions matrix');

it('gives existing workspaces the new permissions without touching per-member changes', function () {
    $workspace = Workspace::factory()->family()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role('family_member')->create();
    MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => 'transactions.add']);

    $familyMember = DB::table('roles')->where('workspace_id', $workspace->id)->where('name', 'family_member')->value('id');
    DB::table('role_has_permissions')->where('role_id', $familyMember)->delete();
    app('cache')->forget(config('permission.cache.key'));

    $migration = require database_path('migrations/2026_10_30_140126_sync_workspace_roles_for_accounts_and_transactions.php');
    $migration->up();

    app(CurrentWorkspace::class)->set($workspace, $membership->load('denials'));
    $membership->user->unsetRelation('roles')->unsetRelation('permissions');

    expect($membership->user->can('transactions.view'))->toBeTrue()
        ->and($membership->user->can('parties.add'))->toBeTrue()
        ->and($membership->user->can('transactions.add'))->toBeFalse();
});
