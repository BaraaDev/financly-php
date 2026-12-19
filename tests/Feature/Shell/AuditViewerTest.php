<?php

use App\Livewire\Audit\Index;
use App\Models\Membership;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Livewire\Livewire;

it('lets the owner filter the change history', function () {
    $workspace = Workspace::factory()->business()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));
    $this->actingAs($workspace->owner);
    $party = Party::factory()->for($workspace)->create(['name' => 'Al Amal Supplies']);
    $party->update(['name' => 'Al Amal Trading']);

    Livewire::test(Index::class, ['workspace' => $workspace])
        ->assertSee('Al Amal Trading')
        ->set('event', 'updated')
        ->set('type', 'party')
        ->assertSee('Al Amal Supplies')
        ->assertSee($workspace->owner->name)
        ->set('type', 'membership')
        ->assertDontSee('Al Amal Supplies');
});

it('shows only this workspace history', function () {
    $workspace = Workspace::factory()->business()->create();
    $other = Workspace::factory()->business()->create();
    Party::factory()->for($other)->create(['name' => 'Elsewhere Ltd']);

    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])->assertDontSee('Elsewhere Ltd');
});

it('refuses members without audit.view', function () {
    $workspace = Workspace::factory()->business()->create();
    $sales = Membership::factory()->inWorkspace($workspace)->role('sales_staff')->create()->user;

    $this->actingAs($sales)->get(route('audit.index', $workspace))->assertForbidden();
});
