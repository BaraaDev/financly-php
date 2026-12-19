<?php

use App\Livewire\WorkspaceSwitcher;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

it('shows the dashboard with the workspace name and color strip', function () {
    $workspace = Workspace::factory()->family()->create(['name' => 'Ali family']);

    $this->actingAs($workspace->owner)
        ->get(route('dashboard', $workspace))
        ->assertOk()
        ->assertSee('Ali family')
        ->assertSee('background: #6345B8', false);
});

it('redirects home to the default workspace', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    MoneyAccount::factory()->for($user->defaultWorkspace)->bank()->create();

    $this->actingAs($user)->get('/home')->assertRedirect(route('dashboard', $user->defaultWorkspace));
});

it('lists only workspaces with an active membership', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $business = Workspace::factory()->business()->create(['name' => 'Al Nour Store']);
    $removed = Workspace::factory()->family()->create(['name' => 'Old family']);
    Membership::factory()->inWorkspace($business, $user)->role('accountant')->create();
    Membership::factory()->inWorkspace($removed, $user)->removed()->create();

    $this->actingAs($user);

    Livewire::test(WorkspaceSwitcher::class, ['workspace' => $user->defaultWorkspace])
        ->assertSee('Al Nour Store')
        ->assertDontSee('Old family');
});

it('hides archived workspaces unless asked', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    Workspace::factory()->family()->archived()->ownedBy($user)->create(['name' => 'Archived family']);

    $this->actingAs($user);

    Livewire::test(WorkspaceSwitcher::class, ['workspace' => $user->defaultWorkspace])
        ->assertDontSee('Archived family')
        ->set('showArchived', true)
        ->assertSee('Archived family');
});
