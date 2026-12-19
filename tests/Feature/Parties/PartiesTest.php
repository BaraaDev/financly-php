<?php

use App\Actions\Parties\ArchiveParty;
use App\Actions\Parties\CreateParty;
use App\Actions\Parties\FindPossibleDuplicates;
use App\Enums\PartyKind;
use App\Enums\PartyRole;
use App\Ledger\Exceptions\PartyHasHistory;
use App\Ledger\PostingLine;
use App\Livewire\Parties\Index;
use App\Models\Membership;
use App\Models\Party;
use App\Models\Workspace;
use Livewire\Livewire;

it('creates a party with several roles in the current workspace only', function () {
    $workspace = Workspace::factory()->business()->create();
    $other = Workspace::factory()->business()->create();
    enterAs($workspace, $workspace->owner);

    $party = app(CreateParty::class)->handle($workspace, [
        'kind' => PartyKind::Person->value,
        'name' => 'أحمد سامي',
        'roles' => ['contact', 'customer'],
        'phone' => '+201001234567',
        'email' => 'ahmed@example.com',
    ]);

    expect($party->workspace_id)->toBe($workspace->id)
        ->and($party->roles->all())->toBe([PartyRole::Contact, PartyRole::Customer]);

    enterAs($other, $other->owner);
    expect(Party::query()->count())->toBe(0);
});

it('finds Arabic names regardless of alef and ta marbuta forms, and English names regardless of case', function () {
    $workspace = Workspace::factory()->create();
    enterAs($workspace, $workspace->owner);
    Party::factory()->for($workspace)->create(['name' => 'أحمد سامي']);
    Party::factory()->for($workspace)->create(['name' => 'Ahmed Samy']);
    Party::factory()->for($workspace)->create(['name' => 'شركة الأمل']);

    expect(Party::query()->search('احمد')->pluck('name')->all())->toBe(['أحمد سامي'])
        ->and(Party::query()->search('AHMED')->pluck('name')->all())->toBe(['Ahmed Samy'])
        ->and(Party::query()->search('شركه الامل')->pluck('name')->all())->toBe(['شركة الأمل']);
});

it('warns about possible duplicates by name or phone without blocking', function () {
    $workspace = Workspace::factory()->create();
    enterAs($workspace, $workspace->owner);
    Party::factory()->for($workspace)->create(['name' => 'أحمد سامي', 'phone' => '+201001234567']);

    $finder = app(FindPossibleDuplicates::class);

    expect($finder->handle($workspace, 'احمد  سامي', null))->toHaveCount(1)
        ->and($finder->handle($workspace, 'Someone else', '+201001234567'))->toHaveCount(1)
        ->and($finder->handle($workspace, 'Someone else', null))->toHaveCount(0);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->call('create')
        ->set('form.name', 'أحمد سامي')
        ->set('form.kind', 'person')
        ->set('form.roles', ['contact'])
        ->call('save')
        ->assertSet('duplicates', fn ($duplicates) => count($duplicates) === 1)
        ->call('save', true)
        ->assertHasNoErrors();

    expect(Party::query()->where('normalized_name', 'احمد سامي')->count())->toBe(2);
});

it('archives instead of deleting and keeps archived parties searchable', function () {
    $workspace = Workspace::factory()->create();
    enterAs($workspace, $workspace->owner);
    $party = Party::factory()->for($workspace)->create(['name' => 'Ahmed Samy']);

    app(ArchiveParty::class)->handle($party);

    expect(Party::query()->active()->count())->toBe(0)
        ->and(Party::query()->archived()->search('ahmed')->count())->toBe(1);
});

it('lets each role act on parties only as allowed', function () {
    $workspace = Workspace::factory()->business()->create();
    $viewer = Membership::factory()->inWorkspace($workspace)->role('read_only')->create()->user;
    $sales = Membership::factory()->inWorkspace($workspace)->role('sales_staff')->create()->user;

    enterAs($workspace, $viewer);
    Livewire::actingAs($viewer)->test(Index::class, ['workspace' => $workspace])
        ->assertOk()
        ->call('create')
        ->assertForbidden();

    enterAs($workspace, $sales);
    Livewire::actingAs($sales)->test(Index::class, ['workspace' => $workspace])
        ->call('create')
        ->set('form.name', 'Al Amal Supplies')
        ->set('form.kind', 'organization')
        ->set('form.roles', ['customer'])
        ->call('save')
        ->assertHasNoErrors();

    expect(Party::query()->where('name', 'Al Amal Supplies')->exists())->toBeTrue();

    $this->actingAs($viewer)->get(route('parties.index', $workspace))->assertOk();
});

it('validates party input', function () {
    $workspace = Workspace::factory()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Index::class, ['workspace' => $workspace])
        ->call('create')
        ->set('form.name', '')
        ->set('form.roles', [])
        ->set('form.email', 'not-an-email')
        ->call('save')
        ->assertHasErrors(['form.name', 'form.roles', 'form.email']);
});

it('blocks deleting a party that has ledger lines, and allows it otherwise', function () {
    $workspace = Workspace::factory()->personal()->create();
    $unused = Party::factory()->for($workspace)->create();
    $debtor = Party::factory()->for($workspace)->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'receivables'), egp('2000'), $debtor),
        PostingLine::credit(ledgerAccount($workspace, 'cash'), egp('2000')),
    ]);

    $unused->delete();
    expect(Party::query()->withoutGlobalScopes()->find($unused->id))->toBeNull();

    expect(fn () => $debtor->delete())->toThrow(PartyHasHistory::class);
});
