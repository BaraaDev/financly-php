<?php

use App\Enums\EntryKind;
use App\Enums\Side;
use App\Ledger\Exceptions\InvalidPostingAccount;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\Exceptions\PartyRequired;
use App\Ledger\Exceptions\UnbalancedEntry;
use App\Ledger\PostingLine;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Workspace;
use Brick\Money\Money;

it('posts a balanced entry with exact base amounts', function () {
    $workspace = Workspace::factory()->personal()->create();

    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), egp('5000')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('5000')),
    ]);

    expect($entry->number)->toBe(1)
        ->and($entry->kind)->toBe(EntryKind::Manual)
        ->and($entry->lines)->toHaveCount(2)
        ->and($entry->lines->sum('base_amount_minor'))->toBe(1_000_000)
        ->and($entry->lines->firstWhere('side', Side::Debit)->amount->isEqualTo(egp('5000')))->toBeTrue();
});

it('refuses an entry off by one piaster and saves nothing', function () {
    $workspace = Workspace::factory()->personal()->create();

    expect(fn () => postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), egp('5000.00')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('4999.99')),
    ]))->toThrow(UnbalancedEntry::class, '0.01');

    expect(JournalEntry::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('refuses group, archived and foreign accounts', function () {
    $workspace = Workspace::factory()->personal()->create();
    $other = Workspace::factory()->personal()->create();
    $group = ledgerAccount($workspace, 'cash_and_banks');
    $archived = LedgerAccount::factory()->for($workspace)->archived()->create();

    foreach ([$group, $archived, ledgerAccount($other, 'bank')] as $bad) {
        expect(fn () => postEntry($workspace, [
            PostingLine::debit($bad, egp('10')),
            PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('10')),
        ]))->toThrow(InvalidPostingAccount::class);
    }
});

it('requires a party on receivables and payables', function () {
    $workspace = Workspace::factory()->personal()->create();

    expect(fn () => postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'receivables'), egp('2000')),
        PostingLine::credit(ledgerAccount($workspace, 'bank'), egp('2000')),
    ]))->toThrow(PartyRequired::class);

    $party = Party::factory()->for($workspace)->create();

    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'receivables'), egp('2000'), $party),
        PostingLine::credit(ledgerAccount($workspace, 'bank'), egp('2000')),
    ]);

    expect($entry->lines->firstWhere('party_id', $party->id))->not->toBeNull();
});

it('converts foreign lines at the rate of the day and asks for a missing rate', function () {
    $workspace = Workspace::factory()->personal()->create();

    expect(fn () => postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('100', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'freelance'), Money::of('100', 'USD')),
    ]))->toThrow(MissingExchangeRate::class);

    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();

    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('100', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'freelance'), Money::of('100', 'USD')),
    ]);

    expect($entry->lines->pluck('base_amount_minor')->all())->toBe([485000, 485000])
        ->and((string) $entry->lines->first()->rate)->toBe('48.5000000000');
});

it('puts a one-piaster conversion difference on exchange differences', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.333', '2026-10-28')->create();

    // 10.01 USD × 48.333 = 483.81333 → 483.81 EGP, against 483.82 EGP paid.
    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('10.01', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'cash'), egp('483.82')),
    ]);

    $fx = $entry->lines->firstWhere('ledger_account_id', ledgerAccount($workspace, 'fx_gain_loss')->id);

    expect($fx->side)->toBe(Side::Debit)
        ->and($fx->base_amount_minor)->toBe(1)
        ->and($entry->lines->where('side', Side::Debit)->sum('base_amount_minor'))
        ->toBe($entry->lines->where('side', Side::Credit)->sum('base_amount_minor'));
});

it('never balances a bigger difference silently', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('10', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'cash'), egp('480')),
    ]);
})->throws(UnbalancedEntry::class);
