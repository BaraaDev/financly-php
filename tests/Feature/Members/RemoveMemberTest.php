<?php

use App\Actions\Members\RemoveMember;
use App\Actions\Workspaces\TransferOwnership;
use App\Models\Membership;
use App\Models\Workspace;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

it('cuts a removed member off on the next web and API request', function () {
    $workspace = Workspace::factory()->business()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();

    $this->actingAs($membership->user)->get(route('dashboard', $workspace))->assertOk();

    app(RemoveMember::class)->handle($membership);

    $this->actingAs($membership->user)->get(route('dashboard', $workspace))->assertNotFound();

    Sanctum::actingAs($membership->user->fresh());
    $this->getJson("/api/v1/workspaces/{$workspace->ulid}")->assertNotFound();
});

it('does not remove the owner', function () {
    $workspace = Workspace::factory()->business()->create();

    app(RemoveMember::class)->handle($workspace->owner->activeMembershipIn($workspace));
})->throws(ValidationException::class);

it('lets ownership move to another member, then the old owner can leave', function () {
    $workspace = Workspace::factory()->family()->create();
    $oldOwner = $workspace->owner;
    $member = Membership::factory()->inWorkspace($workspace)->role('family_member')->create();

    app(TransferOwnership::class)->handle($workspace, $member);

    expect($workspace->refresh()->isOwnedBy($member->user))->toBeTrue()
        ->and($member->refresh()->role)->toBe('family_manager');

    app(RemoveMember::class)->handle($oldOwner->activeMembershipIn($workspace));

    expect($oldOwner->activeMembershipIn($workspace))->toBeNull();
});
