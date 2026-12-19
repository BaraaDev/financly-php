<?php

use App\Ledger\Exceptions\LedgerException;
use App\Ledger\PostingLine;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\Workspace;

it('numbers 20 entries 1 to 20 with failed attempts in between leaving no gaps', function () {
    $workspace = Workspace::factory()->business()->create();
    FinancialPeriod::factory()->for($workspace)->month('2026-09')->closed()->create();

    foreach (range(1, 20) as $index) {
        postEntry($workspace, [
            PostingLine::debit(ledgerAccount($workspace, 'bank'), egp((string) $index)),
            PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp((string) $index)),
        ]);

        try {
            postEntry($workspace, [
                PostingLine::debit(ledgerAccount($workspace, 'bank'), egp('5')),
                PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp($index % 2 === 0 ? '4' : '5')),
            ], date: $index % 2 === 0 ? '2026-10-28' : '2026-09-15');
        } catch (LedgerException) {
            // Unbalanced or closed period: must not consume a number.
        }
    }

    expect(JournalEntry::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->orderBy('number')->pluck('number')->all())
        ->toBe(range(1, 20));
});

it('numbers each workspace separately', function () {
    $first = Workspace::factory()->personal()->create();
    $second = Workspace::factory()->personal()->create();

    foreach ([$first, $second, $first] as $workspace) {
        postEntry($workspace, [
            PostingLine::debit(ledgerAccount($workspace, 'cash'), egp('1')),
            PostingLine::credit(ledgerAccount($workspace, 'opening_equity'), egp('1')),
        ]);
    }

    expect(JournalEntry::query()->withoutGlobalScopes()->where('workspace_id', $first->id)->pluck('number')->all())->toBe([1, 2])
        ->and(JournalEntry::query()->withoutGlobalScopes()->where('workspace_id', $second->id)->pluck('number')->all())->toBe([1]);
});
