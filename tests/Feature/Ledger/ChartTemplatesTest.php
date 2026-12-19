<?php

use App\Ledger\PostingLine;
use App\Livewire\Ledger\ChartOfAccounts;
use App\Models\LedgerAccount;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Livewire\Livewire;

it('gives each workspace type its chart with system keys', function (string $type, array $mustHave, array $mustNotHave) {
    $workspace = Workspace::factory()->{$type}()->create();
    $keys = LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->pluck('system_key')->filter()->all();

    expect($keys)->toContain(...$mustHave);

    foreach ($mustNotHave as $key) {
        expect($keys)->not->toContain($key);
    }
})->with([
    'personal' => ['personal', ['cash', 'bank', 'receivables', 'payables', 'opening_equity', 'salary', 'groceries', 'fx_gain_loss'], ['sales', 'inventory']],
    'family' => ['family', ['cash', 'bank', 'receivables', 'opening_equity'], ['sales']],
    'business' => ['business', ['cash', 'receivables', 'inventory', 'vat_payable', 'vat_recoverable', 'sales', 'cogs', 'retained_earnings'], []],
]);

it('archives an account with entries instead of deleting it', function () {
    $workspace = Workspace::factory()->business()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));
    $groceries = ledgerAccount($workspace, 'groceries');

    postEntry($workspace, [
        PostingLine::debit($groceries, egp('50')),
        PostingLine::credit(ledgerAccount($workspace, 'cash'), egp('50')),
    ]);

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->call('delete', $groceries->id)
        ->assertHasErrors('account')
        ->call('archive', $groceries->id);

    expect($groceries->refresh()->isArchived())->toBeTrue();
});

it('adds a sub-account and deletes an unused one', function () {
    $workspace = Workspace::factory()->business()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
        ->set('code', '1121')
        ->set('name_ar', 'البنك الأهلي')
        ->set('name_en', 'National Bank')
        ->set('parent_id', ledgerAccount($workspace, 'cash_and_banks')->id)
        ->call('save')
        ->assertHasNoErrors();

    $account = LedgerAccount::query()->where('code', '1121')->sole();
    expect($account->type->value)->toBe('asset');

    Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])->call('delete', $account->id);

    expect(LedgerAccount::query()->where('code', '1121')->exists())->toBeFalse();
});

it('adds sub-accounts only under a group account that is not archived', function () {
    $workspace = Workspace::factory()->business()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));
    $archivedGroup = ledgerAccount($workspace, 'cash_and_banks');
    $archivedGroup->update(['archived_at' => now()]);

    foreach ([ledgerAccount($workspace, 'cash'), $archivedGroup] as $parent) {
        Livewire::actingAs($workspace->owner)->test(ChartOfAccounts::class, ['workspace' => $workspace])
            ->set('code', '1199')
            ->set('name_ar', 'خزينة')
            ->set('name_en', 'Till')
            ->set('parent_id', $parent->id)
            ->call('save')
            ->assertHasErrors(['parent_id' => 'exists']);
    }

    expect(LedgerAccount::query()->where('code', '1199')->exists())->toBeFalse();
});
