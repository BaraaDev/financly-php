<?php

use App\Livewire\Onboarding\FirstAccount;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\Workspace;
use Livewire\Livewire;

it('sends visitors of the root address to sign in, and signed-in users home', function () {
    $this->get('/')->assertRedirect(route('login'));

    $user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($user)->get('/')->assertRedirect(route('home'));
});

it('offers the first-account step once to the owner of a new workspace', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->defaultWorkspace;

    $this->actingAs($user)->get(route('home'))->assertRedirect(route('onboarding.first-account', $workspace));

    enterAs($workspace, $user);
    Livewire::test(FirstAccount::class, ['workspace' => $workspace])->call('skip');

    $this->get(route('home'))->assertRedirect(route('dashboard', $workspace));
});

it('goes straight to the dashboard once the workspace has an account, or for members', function () {
    $user = User::factory()->withPersonalWorkspace()->create();
    MoneyAccount::factory()->for($user->defaultWorkspace)->bank()->create();

    $this->actingAs($user)->get(route('home'))->assertRedirect(route('dashboard', $user->defaultWorkspace));

    $family = Workspace::factory()->family()->create();
    $member = Membership::factory()->inWorkspace($family)->role('family_member')->create()->user;
    $member->update(['default_workspace_id' => $family->id]);

    $this->actingAs($member)->get(route('home'))->assertRedirect(route('dashboard', $family));
});
