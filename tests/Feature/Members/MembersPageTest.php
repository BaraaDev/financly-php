<?php

use App\Livewire\Members\Index;
use App\Mail\WorkspaceInvitation;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function openMembersPage(Workspace $workspace, User $user): Testable
{
    app(CurrentWorkspace::class)->set($workspace, $user->activeMembershipIn($workspace)->load('denials'));

    return Livewire::actingAs($user)->test(Index::class, ['workspace' => $workspace]);
}

it('invites a member from the page', function () {
    Mail::fake();
    $workspace = Workspace::factory()->business()->create();

    openMembersPage($workspace, $workspace->owner)
        ->set('inviteEmail', 'rania@example.com')
        ->set('inviteRole', 'accountant')
        ->call('invite')
        ->assertHasNoErrors()
        ->assertSee('rania@example.com');

    Mail::assertQueued(WorkspaceInvitation::class);
});

it('saves an unchecked permission as a denial for that member', function () {
    $workspace = Workspace::factory()->business()->create();
    $member = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();

    openMembersPage($workspace, $workspace->owner)
        ->call('editPermissions', $member->id)
        ->assertSet('checked.parties.view', true)
        ->set('checked.parties.view', false)
        ->set('checked.members.add', true)
        ->call('savePermissions');

    expect($member->denials()->pluck('permission')->all())->toBe(['parties.view']);

    setPermissionsTeamId($workspace->id);
    expect($member->user->fresh()->getDirectPermissions()->pluck('name')->all())->toBe(['members.add']);
});

it('shows the owner without edit controls', function () {
    $workspace = Workspace::factory()->business()->create();

    openMembersPage($workspace, $workspace->owner)
        ->assertSee(__('members.owner_note'))
        ->call('editPermissions', $workspace->owner->activeMembershipIn($workspace)->id)
        ->assertForbidden();
});

it('does not let a business manager remove the owner', function () {
    $workspace = Workspace::factory()->business()->create();
    $manager = Membership::factory()->inWorkspace($workspace)->role('business_manager')->create()->user;

    openMembersPage($workspace, $manager)
        ->call('remove', $workspace->owner->activeMembershipIn($workspace)->id)
        ->assertForbidden();
});

it('refuses a resend from a member who cannot invite before looking for the invitation', function () {
    $workspace = Workspace::factory()->business()->create();
    $accountant = Membership::factory()->inWorkspace($workspace)->role('accountant')->create()->user;

    openMembersPage($workspace, $accountant)
        ->call('resend', 999999)
        ->assertForbidden();
});
