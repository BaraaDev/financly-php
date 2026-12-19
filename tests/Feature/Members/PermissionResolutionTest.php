<?php

use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Spatie\Permission\Models\Role;

function enterWorkspace(Workspace $workspace, User $user): void
{
    app(CurrentWorkspace::class)->set($workspace, $user->activeMembershipIn($workspace)?->load('denials'));
    $user->unsetRelation('roles')->unsetRelation('permissions');
}

it('grants what the role allows and nothing more', function () {
    $workspace = Workspace::factory()->business()->create();
    $accountant = Membership::factory()->inWorkspace($workspace)->role('accountant')->create()->user;

    enterWorkspace($workspace, $accountant);

    expect($accountant->can('ledger.add'))->toBeTrue()
        ->and($accountant->can('periods.approve'))->toBeTrue()
        ->and($accountant->can('members.add'))->toBeFalse()
        ->and($accountant->can('ledger.delete'))->toBeFalse();
});

it('removes a denied permission from one member only', function () {
    $workspace = Workspace::factory()->business()->create();
    $first = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    $second = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();

    MembershipPermissionDenial::create(['membership_id' => $first->id, 'permission' => 'parties.view']);

    enterWorkspace($workspace, $first->user);
    expect($first->user->can('parties.view'))->toBeFalse();

    enterWorkspace($workspace, $second->user);
    expect($second->user->can('parties.view'))->toBeTrue();
});

it('adds a direct grant to one member', function () {
    $workspace = Workspace::factory()->business()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('read_only')->create()->user;

    enterWorkspace($workspace, $member);
    expect($member->can('parties.add'))->toBeFalse();

    $member->givePermissionTo('parties.add');
    enterWorkspace($workspace, $member);

    expect($member->can('parties.add'))->toBeTrue();
});

it('always lets the owner act, even with a denial on record', function () {
    $workspace = Workspace::factory()->business()->create();
    $ownerMembership = $workspace->owner->activeMembershipIn($workspace);

    MembershipPermissionDenial::create(['membership_id' => $ownerMembership->id, 'permission' => 'ledger.add']);
    enterWorkspace($workspace, $workspace->owner);

    expect($workspace->owner->can('ledger.add'))->toBeTrue();
});

it('keeps roles of one workspace out of another', function () {
    $business = Workspace::factory()->business()->create();
    $family = Workspace::factory()->family()->create();
    $accountant = Membership::factory()->inWorkspace($business)->role('accountant')->create()->user;
    Membership::factory()->inWorkspace($family, $accountant)->role('read_only')->create();

    enterWorkspace($family, $accountant);

    expect($accountant->can('ledger.add'))->toBeFalse()
        ->and($accountant->can('parties.view'))->toBeTrue();
});

it('checks a permission without loading the roles of other workspaces', function () {
    $other = Workspace::factory()->business()->create();
    $workspace = Workspace::factory()->business()->create();
    $accountant = Membership::factory()->inWorkspace($workspace)->role('accountant')->create()->user;

    enterWorkspace($workspace, $accountant);

    $loadedFrom = [];
    Role::retrieved(function (Role $role) use (&$loadedFrom): void {
        $loadedFrom[] = $role->workspace_id;
    });

    expect($accountant->can('ledger.add'))->toBeTrue()
        ->and($loadedFrom)->not->toContain($other->id);
});

it('refuses everything without a current workspace', function () {
    $workspace = Workspace::factory()->create();

    app(CurrentWorkspace::class)->clear();

    expect($workspace->owner->can('parties.view'))->toBeFalse();
});
