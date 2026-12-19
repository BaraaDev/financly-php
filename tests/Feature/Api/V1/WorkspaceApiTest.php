<?php

use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Sanctum\Sanctum;

it('returns the workspace with the caller effective permissions', function () {
    $workspace = Workspace::factory()->business()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => 'parties.view']);

    Sanctum::actingAs($membership->user);

    $response = $this->getJson("/api/v1/workspaces/{$workspace->ulid}")
        ->assertOk()
        ->assertJsonPath('id', $workspace->ulid)
        ->assertJsonPath('type', 'business')
        ->assertJsonPath('role', 'accountant')
        ->assertJsonPath('member_count', 2);

    expect($response->json('permissions'))->toContain('ledger.add', 'periods.approve')
        ->not->toContain('parties.view', 'members.add');
});

it('looks like not found to non-members', function () {
    $workspace = Workspace::factory()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}")->assertNotFound();
});

it('requires a token', function () {
    $workspace = Workspace::factory()->create();

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}")->assertUnauthorized();
});
