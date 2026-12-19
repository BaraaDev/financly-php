<?php

use App\Enums\EntryKind;
use App\Ledger\Exceptions\AlreadyReversed;
use App\Ledger\Exceptions\BaseCurrencyLocked;
use App\Ledger\Exceptions\ImmutableEntry;
use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Models\ExchangeRate;
use App\Models\Workspace;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

it('refuses to change or delete a posted entry or its lines', function () {
    $workspace = Workspace::factory()->personal()->create();
    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('100')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('100')),
    ]);

    expect(fn () => $entry->update(['description' => 'changed']))->toThrow(ImmutableEntry::class)
        ->and(fn () => $entry->delete())->toThrow(ImmutableEntry::class)
        ->and(fn () => $entry->lines->first()->update(['amount_minor' => 1]))->toThrow(ImmutableEntry::class);
});

it('reverses at the original rates and brings the trial balance back', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();
    $poster = app(LedgerPoster::class);

    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('100', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'freelance'), Money::of('100', 'USD')),
    ]);
    ExchangeRate::factory()->for($workspace)->usdToEgp('50.00', '2026-10-30')->create();

    $reversal = $poster->reverse($entry, CarbonImmutable::parse('2026-10-30'), $workspace->owner);

    expect($reversal->kind)->toBe(EntryKind::Reversal)
        ->and($reversal->reverses_id)->toBe($entry->id)
        ->and($reversal->number)->toBe(2)
        ->and($reversal->lines->pluck('base_amount_minor')->all())->toBe([485000, 485000]);

    $trial = $poster->trialBalance($workspace, CarbonImmutable::parse('2026-10-31'));
    expect($trial->isBalanced())->toBeTrue()
        ->and($trial->balanceOf(ledgerAccount($workspace, 'bank'))->isZero())->toBeTrue();
});

it('does not reverse twice or reverse a reversal', function () {
    $workspace = Workspace::factory()->personal()->create();
    $poster = app(LedgerPoster::class);
    $entry = postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('100')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('100')),
    ]);
    $reversal = $poster->reverse($entry, CarbonImmutable::parse('2026-10-29'));

    expect(fn () => $poster->reverse($entry, CarbonImmutable::parse('2026-10-29')))->toThrow(AlreadyReversed::class)
        ->and(fn () => $poster->reverse($reversal, CarbonImmutable::parse('2026-10-29')))->toThrow(AlreadyReversed::class);
});

it('locks the base currency once entries exist', function () {
    $workspace = Workspace::factory()->personal()->create();
    $workspace->update(['base_currency' => 'USD']);
    $workspace->update(['base_currency' => 'EGP']);

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('1')),
        PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('1')),
    ]);

    $workspace->update(['base_currency' => 'USD']);
})->throws(BaseCurrencyLocked::class);
