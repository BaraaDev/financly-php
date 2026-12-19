<?php

use App\Models\Category;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Sanctum\Sanctum;

it('lists categories by kind and archived state', function () {
    $workspace = Workspace::factory()->personal()->create();
    Category::factory()->for($workspace)->archived()->create(['name_ar' => 'قديم']);
    Sanctum::actingAs($workspace->owner);
    $base = "/api/v1/workspaces/{$workspace->ulid}/categories";

    $this->getJson($base.'?kind=income')->assertOk()->assertJsonCount(4)->assertJsonPath('0.kind', 'income');
    $this->getJson($base.'?kind=expense')->assertJsonCount(7);
    $this->getJson($base.'?archived=1')->assertJsonCount(1)->assertJsonPath('0.name', 'قديم');
});

it('creates a sub-category for members who may edit transactions only', function () {
    $workspace = Workspace::factory()->family()->create();
    $transport = category($workspace, 'transport');
    Sanctum::actingAs($workspace->owner);

    $this->postJson("/api/v1/workspaces/{$workspace->ulid}/categories", [
        'kind' => 'expense', 'parent' => $transport->ulid, 'name_ar' => 'وقود', 'name_en' => 'Fuel', 'icon' => 'fuel',
    ])->assertCreated()->assertJsonPath('parent', $transport->ulid)->assertJsonPath('name_en', 'Fuel');

    Sanctum::actingAs(Membership::factory()->inWorkspace($workspace)->role('family_member')->create()->user);
    $this->postJson("/api/v1/workspaces/{$workspace->ulid}/categories", ['kind' => 'expense', 'name_ar' => 'س', 'name_en' => 'S'])->assertForbidden();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/categories")->assertNotFound();
});
