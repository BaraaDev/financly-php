<?php

use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\Exceptions\UnbalancedEntry;
use App\Ledger\PostingLine;
use App\Models\ExchangeRate;
use App\Models\JournalLine;
use App\Models\Workspace;
use Brick\Math\BigDecimal;
use Brick\Money\Money;

it('looks up the day rate when a line has no rate, exactly as before', function () {
    $workspace = Workspace::factory()->personal()->create();

    expect(fn () => postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('100', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'freelance'), Money::of('100', 'USD')),
    ]))->toThrow(MissingExchangeRate::class);

    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('100', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'freelance'), Money::of('100', 'USD')),
    ]);

    expect(JournalLine::query()->pluck('base_amount_minor')->unique()->all())->toBe([485000]);
});

it('uses a given rate without looking one up', function () {
    $workspace = Workspace::factory()->personal()->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), egp('4850')),
        PostingLine::credit(ledgerAccount($workspace, 'cash'), Money::of('100', 'USD'), rate: BigDecimal::of('48.5')),
    ]);

    $usdLine = JournalLine::query()->where('currency', 'USD')->sole();

    expect($usdLine->base_amount_minor)->toBe(485000)
        ->and((string) $usdLine->rate)->toBe('48.5000000000');
});

it('still refuses unbalanced entries when rates are given', function () {
    $workspace = Workspace::factory()->personal()->create();

    expect(fn () => postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), egp('5000')),
        PostingLine::credit(ledgerAccount($workspace, 'cash'), Money::of('100', 'USD'), rate: BigDecimal::of('48.5')),
    ]))->toThrow(UnbalancedEntry::class);
});
