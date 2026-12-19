<?php

use App\Actions\Members\ChangeRole;
use App\Actions\Members\SetMemberPermissions;
use App\Models\AuditRecord;
use App\Models\Membership;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;

function actAsMemberOf(Workspace $workspace, Membership $membership): void
{
    app(CurrentWorkspace::class)->set($workspace, $membership->fresh()->load('denials'));
    $membership->user->unsetRelation('roles')->unsetRelation('permissions');
}

it('denies one permission to one accountant only, and records the change', function () {
    $workspace = Workspace::factory()->business()->create();
    $first = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    $second = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    $this->actingAs($workspace->owner);

    app(SetMemberPermissions::class)->handle($first, grants: [], denials: ['parties.view']);

    actAsMemberOf($workspace, $first);
    expect($first->user->can('parties.view'))->toBeFalse();

    actAsMemberOf($workspace, $second);
    expect($second->user->can('parties.view'))->toBeTrue();

    $audit = AuditRecord::query()->where('event', 'permission_changed')->sole();
    expect($audit->user_id)->toBe($workspace->owner->id)
        ->and($audit->new_values['denials'])->toBe(['parties.view']);
});

it('grants an extra permission to one member', function () {
    $workspace = Workspace::factory()->business()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('read_only')->create();

    app(SetMemberPermissions::class)->handle($member, grants: ['parties.add'], denials: []);

    actAsMemberOf($workspace, $member);
    expect($member->user->can('parties.add'))->toBeTrue();
});

it('replaces earlier adjustments when saved again', function () {
    $workspace = Workspace::factory()->business()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();

    app(SetMemberPermissions::class)->handle($member, grants: ['members.add'], denials: ['parties.view']);
    app(SetMemberPermissions::class)->handle($member, grants: [], denials: []);

    actAsMemberOf($workspace, $member);
    expect($member->user->can('members.add'))->toBeFalse()
        ->and($member->user->can('parties.view'))->toBeTrue();
});

it('changes a member role', function () {
    $workspace = Workspace::factory()->business()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('read_only')->create();

    app(ChangeRole::class)->handle($member, 'accountant');

    actAsMemberOf($workspace, $member);
    expect($member->user->can('ledger.add'))->toBeTrue()
        ->and($member->refresh()->role)->toBe('accountant');
});
