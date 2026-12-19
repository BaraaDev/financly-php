<?php

use App\Ledger\ChartOfAccounts\AccountTree;
use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Livewire\Ledger\ChartOfAccounts;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

it('puts each account under its parent with the total of the accounts below it', function () {
    $workspace = Workspace::factory()->business()->create();
    $cash = ledgerAccount($workspace, 'cash');
    $groceries = ledgerAccount($workspace, 'groceries');

    postEntry($workspace, [PostingLine::debit($cash, egp('300')), PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('300'))]);
    postEntry($workspace, [PostingLine::debit($groceries, egp('50')), PostingLine::credit($cash, egp('50'))]);

    $accounts = LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->get();
    $tree = AccountTree::rows($accounts, app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-10-28')));
    $rows = collect($tree)->keyBy(fn (array $row): string => $row['account']->code);
    $assets = $rows['1000']['account']->id;
    $cashAndBanks = $rows['1100']['account']->id;

    expect(array_map(fn (array $row): string => $row['account']->code, array_slice($tree, 0, 3)))->toBe(['1000', '1100', '1110'])
        ->and($rows['1000'])->depth->toBe(0)->ancestors->toBe([])->has_children->toBeTrue()->balance_minor->toBe(25000)
        ->and($rows['1100'])->depth->toBe(1)->ancestors->toBe([$assets])->balance_minor->toBe(25000)
        ->and($rows['1110'])->depth->toBe(2)->ancestors->toBe([$assets, $cashAndBanks])->has_children->toBeFalse()->balance_minor->toBe(25000)
        ->and($rows['1120'])->balance_minor->toBe(0)
        ->and($rows['3000'])->balance_minor->toBe(30000)
        ->and($rows['5000'])->balance_minor->toBe(5000)
        ->and($rows['5200'])->balance_minor->toBe(5000);
});

it('adds a group account and an account under it', function () {
    $workspace = Workspace::factory()->business()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));
    $assets = LedgerAccount::query()->where('code', '1000')->sole();

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->set('code', '1900')
        ->set('name_ar', 'فروع')
        ->set('name_en', 'Branches')
        ->set('parent_id', $assets->id)
        ->set('is_group', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('is_group', false);

    $group = LedgerAccount::query()->where('code', '1900')->sole();

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->set('code', '1901')
        ->set('name_ar', 'فرع المعادي')
        ->set('name_en', 'Maadi branch')
        ->set('parent_id', $group->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($group)->is_postable->toBeFalse()->parent_id->toBe($assets->id)
        ->and(LedgerAccount::query()->where('code', '1901')->sole())
        ->is_postable->toBeTrue()
        ->parent_id->toBe($group->id)
        ->type->toBe($assets->type);
});

it('shows the balance of a group on the screen', function () {
    $workspace = Workspace::factory()->business()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('1234')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('1234')),
    ], date: CarbonImmutable::today()->toDateString());

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->assertSee('1,234.00');
});
