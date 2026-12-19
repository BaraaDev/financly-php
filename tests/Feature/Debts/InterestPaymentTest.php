<?php

use App\Enums\DebtDirection;
use App\Enums\InterestMethod;
use App\Enums\RatePeriod;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\DebtSummary;
use App\Support\Finance\InterestTerms;

beforeEach(function () {
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->party = Party::factory()->for($this->workspace)->create();
});

it('posts interest received to interest income and principal to receivables', function () {
    $debt = lend($this->workspace, $this->party, '12000', $this->nbe, installments: 12, interest: InterestTerms::rate(10, RatePeriod::Yearly, InterestMethod::Simple));
    $first = $debt->installments[0];

    payDebt($debt, '1100', $this->nbe);

    expect($first->interest_minor)->toBe(10_000)
        ->and(ledgerBalance($this->workspace, 'interest_income'))->toBe(-10_000)
        ->and(ledgerBalance($this->workspace, 'receivables', $this->party))->toBe(1_200_000 - 100_000)
        ->and(ledgerBalance($this->workspace, $this->nbe))->toBe(-1_200_000 + 110_000);
});

it('posts interest paid to interest expense on a reducing-balance loan', function () {
    $loan = lend($this->workspace, $this->party, '232200', $this->nbe, direction: DebtDirection::IOwe, installments: 36, interest: InterestTerms::rate(18, RatePeriod::Yearly, InterestMethod::ReducingBalance));
    $first = $loan->installments[0];

    payDebt($loan, '8394.59', $this->nbe);

    expect($first->interest_minor)->toBe(348_300)
        ->and(ledgerBalance($this->workspace, 'interest_expense'))->toBe(348_300)
        ->and(ledgerBalance($this->workspace, 'payables', $this->party))->toBe(-23_220_000 + 839_459 - 348_300)
        ->and($loan->refresh()->installments[0]->remainingMinor())->toBe(0);
});

it('totals what is owed without unpaid interest, so the totals equal the ledger', function () {
    $debt = lend($this->workspace, $this->party, '12000', $this->nbe, installments: 12, interest: InterestTerms::rate(10, RatePeriod::Yearly, InterestMethod::Simple));
    payDebt($debt, '1100', $this->nbe);

    expect(DebtSummary::for($this->workspace)['owed_to_me']->getMinorAmount()->toInt())
        ->toBe(ledgerBalance($this->workspace, 'receivables', $this->party))
        ->toBe(1_100_000);
});
