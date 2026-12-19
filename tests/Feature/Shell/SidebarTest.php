<?php

use App\Models\Membership;
use App\Models\MembershipPermissionDenial;
use App\Models\Workspace;

it('shows transactions and accounts after home for members who may view them', function () {
    $workspace = Workspace::factory()->personal()->create();

    $html = $this->actingAs($workspace->owner)->get(route('dashboard', $workspace))->assertOk()->getContent();

    $home = mb_strpos($html, __('nav.home'));
    $transactions = mb_strpos($html, route('transactions.index', $workspace));
    $accounts = mb_strpos($html, route('accounts.index', $workspace));

    expect($transactions)->toBeGreaterThan($home)->and($accounts)->toBeGreaterThan($transactions);
});

it('hides the items without the view permission', function () {
    $workspace = Workspace::factory()->business()->create();
    $membership = Membership::factory()->inWorkspace($workspace)->role('accountant')->create();
    MembershipPermissionDenial::create(['membership_id' => $membership->id, 'permission' => 'transactions.view']);

    $this->actingAs($membership->user)->get(route('dashboard', $workspace))
        ->assertOk()
        ->assertDontSee(route('transactions.index', $workspace))
        ->assertSee(route('accounts.index', $workspace));
});

it('marks the current item as active', function () {
    $workspace = Workspace::factory()->personal()->create();

    $html = $this->actingAs($workspace->owner)->get(route('accounts.index', $workspace))->assertOk()->getContent();
    $link = preg_quote('href="'.route('accounts.index', $workspace).'"', '/');

    expect(preg_match('/'.$link.'\s+wire:navigate(\.hover)?\s+aria-current="page"/', $html))->toBe(1);
});
