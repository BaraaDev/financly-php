<?php

use App\Models\Party;
use App\Models\Workspace;

it('adds a party, warning about a likely duplicate first', function () {
    $workspace = Workspace::factory()->family()->create();
    Party::factory()->for($workspace)->create(['name' => 'أحمد سامي']);

    signedInVisit($workspace, 'parties.index')
        ->click(':nth-match(button[wire\:click="create"], 1)')
        ->type('#form\.name', 'احمد سامي')
        ->click('#dialog-party-title ~ form button[type="submit"]')
        ->assertVisible('#dialog-party-title ~ form [role="status"]')
        ->click('button[wire\:click="save(true)"]')
        ->assertMissing('#dialog-party-title')
        ->assertNoJavascriptErrors();

    expect(Party::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('opens the members page and its invite dialog', function () {
    $workspace = Workspace::factory()->family()->create();

    signedInVisit($workspace, 'members.index')
        ->click('button[x-on\:click*="\'invite\'"]')
        ->assertVisible('#dialog-invite-title')
        ->assertNoJavascriptErrors();
});
