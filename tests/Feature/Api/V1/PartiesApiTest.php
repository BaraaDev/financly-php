<?php

use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\Party;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Sanctum\Sanctum;

it('lists parties with search, role and archived filters', function () {
    $workspace = Workspace::factory()->create();
    Party::factory()->for($workspace)->customer()->create(['name' => 'Al Amal Supplies']);
    Party::factory()->for($workspace)->create(['name' => 'Ahmed Samy']);
    Party::factory()->for($workspace)->archived()->create(['name' => 'Old Contact']);
    Sanctum::actingAs($workspace->owner);

    $base = "/api/v1/workspaces/{$workspace->ulid}/parties";

    $this->getJson($base)->assertOk()->assertJsonCount(2, 'data')->assertJsonStructure(['data' => [['id', 'kind', 'name', 'roles', 'phone', 'email', 'archived']], 'meta' => ['next_cursor']]);
    $this->getJson($base.'?q=ahmed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ahmed Samy');
    $this->getJson($base.'?role=customer')->assertJsonCount(1, 'data')->assertJsonPath('data.0.roles', ['customer']);
    $this->getJson($base.'?archived=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Old Contact');
});

it('pages with a cursor', function () {
    $workspace = Workspace::factory()->create();
    Party::factory()->for($workspace)->count(30)->create();
    Sanctum::actingAs($workspace->owner);

    $first = $this->getJson("/api/v1/workspaces/{$workspace->ulid}/parties")->assertJsonCount(25, 'data');
    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/parties?cursor=".$first->json('meta.next_cursor'))->assertJsonCount(5, 'data');
});

it('hides parties from outsiders and from members without permission', function () {
    $workspace = Workspace::factory()->business()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => 'parties.view']);

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/parties")->assertNotFound();

    Sanctum::actingAs($membership->user);
    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/parties")->assertForbidden();
});
