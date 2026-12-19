<?php

use App\Enums\DebtDirection;
use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\PartyStatement;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);
    $debt = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6, startedOn: '2026-08-20');
    payDebt($debt, '2000', $this->nbe, '2026-09-05');
    payDebt($debt, '1200', $this->nbe, '2026-10-01');
    lend($this->workspace, $this->ahmed, '500', direction: DebtDirection::IOwe, startedOn: '2026-09-10');
    enterAs($this->workspace, $this->workspace->owner);
});

it('gives the opening, running and closing balance for a period', function () {
    [$egp] = PartyStatement::for($this->workspace, $this->ahmed, CarbonImmutable::parse('2026-09-01'), CarbonImmutable::parse('2026-10-31'));

    expect($egp['opening']->getMinorAmount()->toInt())->toBe(1_200_000)
        ->and(array_map(fn (array $row): int => $row['balance']->getMinorAmount()->toInt(), $egp['rows']))->toBe([1_000_000, 950_000, 830_000])
        ->and($egp['closing']->getMinorAmount()->toInt())->toBe(830_000);
});

it('keeps each currency in its own table', function () {
    ExchangeRate::factory()->for($this->workspace)->create(['from_currency' => 'USD', 'to_currency' => 'EGP', 'rate' => '48.5', 'effective_on' => '2026-08-20']);
    lend($this->workspace, $this->ahmed, '100', currency: 'USD');

    expect(collect(PartyStatement::for($this->workspace, $this->ahmed))->pluck('currency')->sort()->values()->all())->toBe(['EGP', 'USD']);
});

it('exports the same rows as the screen as CSV with a byte order mark', function () {
    $response = $this->actingAs($this->workspace->owner)
        ->get(route('parties.statement.export', ['workspace' => $this->workspace, 'party' => $this->ahmed, 'from' => '2026-09-01']));

    $csv = $response->streamedContent();
    $lines = array_values(array_filter(explode("\n", $csv)));

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($lines)->toHaveCount(1 + 1 + 3 + 1)
        ->and($lines[2])->toContain('2026-09-05')->toContain('2000');

    $this->get(route('parties.statement', [$this->workspace, $this->ahmed]))->assertOk()->assertSee('أحمد سامي')->assertSee('8,300.00');
});

it('hides another workspace\'s party', function () {
    $other = Workspace::factory()->personal()->create();
    $stranger = Party::factory()->for($other)->create();

    $this->actingAs($this->workspace->owner)->get(route('parties.statement', [$this->workspace, $stranger]))->assertNotFound();
});
