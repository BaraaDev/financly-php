<?php

use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Route::middleware(['web', 'auth', 'workspace.member'])
        ->get('/__test/w/{workspace}', fn () => response()->json([
            'workspace' => app(CurrentWorkspace::class)->workspace()->ulid,
        ]));

    Route::middleware(['api', 'auth:sanctum', 'workspace.member'])
        ->get('/api/__test/w/{workspace}', fn () => response()->json([
            'workspace' => app(CurrentWorkspace::class)->workspace()->ulid,
        ]));
});

it('binds the current workspace for an active member', function () {
    $workspace = Workspace::factory()->create();

    $this->actingAs($workspace->owner)
        ->get("/__test/w/{$workspace->ulid}")
        ->assertOk()
        ->assertJson(['workspace' => $workspace->ulid]);
});

it('looks like not found to users outside the workspace', function () {
    $workspace = Workspace::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get("/__test/w/{$workspace->ulid}")
        ->assertNotFound();
});

it('looks like not found to removed members', function () {
    $membership = Membership::factory()->role('accountant')->removed()->create();

    $this->actingAs($membership->user)
        ->get("/__test/w/{$membership->workspace->ulid}")
        ->assertNotFound();
});

it('looks like not found for an unknown workspace', function () {
    $this->actingAs(User::factory()->create())
        ->get('/__test/w/01JDOESNOTEXIST0000000000000')
        ->assertNotFound();
});

it('applies the same isolation to the API', function () {
    $workspace = Workspace::factory()->create();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/__test/w/{$workspace->ulid}")->assertNotFound();

    Sanctum::actingAs($workspace->owner);
    $this->getJson("/api/__test/w/{$workspace->ulid}")->assertOk();
});
