<?php

use App\Models\Membership;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceRoles;

/**
 * Expectations copied from contracts/permissions-matrix.md.
 */
dataset('matrix', [
    ['family', 'family_member', 'parties.add', true],
    ['family', 'family_member', 'parties.delete', false],
    ['family', 'family_member', 'ledger.view', false],
    ['family', 'family_member', 'members.add', false],
    ['family', 'read_only', 'parties.view', true],
    ['family', 'read_only', 'parties.add', false],
    ['business', 'business_manager', 'members.add', true],
    ['business', 'business_manager', 'parties.delete', true],
    ['business', 'business_manager', 'ledger.add', false],
    ['business', 'business_manager', 'workspace.edit', true],
    ['business', 'accountant', 'ledger.add', true],
    ['business', 'accountant', 'ledger.approve', true],
    ['business', 'accountant', 'ledger.edit', false],
    ['business', 'accountant', 'ledger.delete', false],
    ['business', 'accountant', 'periods.approve', true],
    ['business', 'accountant', 'members.add', false],
    ['business', 'accountant', 'audit.view', true],
    ['business', 'sales_staff', 'parties.add', true],
    ['business', 'sales_staff', 'currencies.add', false],
    ['business', 'sales_staff', 'members.view', false],
    ['business', 'purchasing_staff', 'parties.edit', true],
    ['business', 'inventory_officer', 'parties.add', false],
    ['business', 'inventory_officer', 'parties.view', true],
    ['business', 'read_only', 'workspace.view', true],
    ['business', 'read_only', 'parties.edit', false],
    ['business', 'read_only', 'ledger.view', false],
]);

it('gives each default role exactly its documented permissions', function (string $type, string $role, string $permission, bool $expected) {
    $workspace = Workspace::factory()->{$type}()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role($role)->create();

    app(CurrentWorkspace::class)->set($workspace, $membership->load('denials'));

    expect($membership->user->can($permission))->toBe($expected);
})->with('matrix');

it('gives the owner every permission', function (string $type) {
    $workspace = Workspace::factory()->{$type}()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));

    foreach (WorkspaceRoles::permissionNames() as $permission) {
        expect($workspace->owner->can($permission))->toBeTrue();
    }
})->with(['personal', 'family', 'business']);

it('enforces the members area on the web page', function () {
    $workspace = Workspace::factory()->business()->create();
    $sales = Membership::factory()->inWorkspace($workspace)->role('sales_staff')->create()->user;
    $manager = Membership::factory()->inWorkspace($workspace)->role('business_manager')->create()->user;

    $this->actingAs($sales)->get(route('members.index', $workspace))->assertForbidden();
    $this->actingAs($manager)->get(route('members.index', $workspace))->assertOk();
});
