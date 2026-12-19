<?php

use App\Ledger\PostingLine;
use App\Models\ExchangeRate;
use App\Models\JournalLine;
use App\Models\Workspace;
use Brick\Money\Money;

it('keeps the base value of a posted entry when rates change afterwards', function () {
    $workspace = Workspace::factory()->personal()->create();
    $rate = ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();

    postEntry($workspace, [
        PostingLine::debit(ledgerAccount($workspace, 'bank'), Money::of('100', 'USD')),
        PostingLine::credit(ledgerAccount($workspace, 'freelance'), Money::of('100', 'USD')),
    ]);

    ExchangeRate::factory()->for($workspace)->usdToEgp('50.00', '2026-10-30')->create();
    $rate->update(['rate' => '49.00']);

    $lines = JournalLine::query()->get();

    expect($lines->pluck('base_amount_minor')->unique()->all())->toBe([485000])
        ->and($lines->first()->base_amount->isEqualTo(Money::of('4850', 'EGP')))->toBeTrue()
        ->and((string) $lines->first()->rate)->toBe('48.5000000000');
});
