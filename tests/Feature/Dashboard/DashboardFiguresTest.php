<?php

use App\Actions\Transactions\CorrectTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\LedgerAccountType;
use App\Enums\TransactionKind;
use App\Ledger\LedgerPoster;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\DashboardFigures;
use App\Support\Finance\TransactionFilters;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($this->workspace)->usdToEgp('48.50', '2026-10-01')->create();
    ExchangeRate::factory()->for($this->workspace)->usdToEgp('47.67', '2026-10-30')->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('96420')->openedOn('2026-04-01')->create();
    $this->cib = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('58000')->openedOn('2026-04-01')->create();
    $this->usd = MoneyAccount::factory()->for($this->workspace)->bank()->inCurrency('USD')->withOpeningBalance('1200')->create();
    $this->card = MoneyAccount::factory()->for($this->workspace)->card()->withOpeningBalance('2000')->create();
    $this->fuel = Category::factory()->subOf(category($this->workspace, 'transport'))->create(['name_ar' => 'وقود']);

    record($this->cib, TransactionKind::Income, '38900', category($this->workspace, 'salary'), '2026-09-28');
    record($this->nbe, TransactionKind::Expense, '22200', category($this->workspace, 'housing'), '2026-09-05');
    record($this->cib, TransactionKind::Income, '32000', category($this->workspace, 'salary'), '2026-10-28');
    record($this->usd, TransactionKind::Income, '190', category($this->workspace, 'freelance'), '2026-10-01');
    record($this->nbe, TransactionKind::Expense, '8200', category($this->workspace, 'housing'), '2026-10-03');
    record($this->nbe, TransactionKind::Expense, '5640', category($this->workspace, 'groceries'), '2026-10-12');
    record($this->card, TransactionKind::Expense, '3400', category($this->workspace, 'restaurants'), '2026-10-14');
    record($this->cib, TransactionKind::Expense, '2000', category($this->workspace, 'transport'), '2026-10-15');
    record($this->cib, TransactionKind::Expense, '900', $this->fuel, '2026-10-16');
    record($this->nbe, TransactionKind::Expense, '2100', category($this->workspace, 'education'), '2026-10-17');
    record($this->nbe, TransactionKind::Expense, '500', category($this->workspace, 'health'), '2026-10-18');
    record($this->cib, TransactionKind::Transfer, '10000', to: $this->nbe, date: '2026-10-29');
    record($this->nbe, TransactionKind::Expense, '3000', category($this->workspace, 'housing'), '2026-11-05');
});

it('reports available money and net worth that reconcile with the trial balance', function () {
    $figures = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-10-01'));
    $trial = app(LedgerPoster::class)->trialBalance($this->workspace, CarbonImmutable::parse('2026-10-30'));

    $ledgerNet = collect($trial->rows)
        ->filter(fn ($row) => in_array($row['account']->type, [LedgerAccountType::Asset, LedgerAccountType::Liability], true))
        ->sum(fn ($row) => $row['debit_minor'] - $row['credit_minor']);
    $usdValueToday = Money::of('1390', 'USD')->getAmount()->multipliedBy('47.67');
    $usdRecorded = Money::of('1390', 'USD')->getAmount()->multipliedBy('48.50');

    expect((string) $figures['available']['value']->getAmount())->toBe('250041.30')
        ->and($figures['available']['accounts'])->toBe(3)
        ->and($figures['available']['currencies'])->toBe(2)
        ->and($figures['net_worth']['value']->getMinorAmount()->toInt())
        ->toBe($ledgerNet + $usdValueToday->minus($usdRecorded)->multipliedBy(100)->toInt());
});

it('equals the transactions list summary and the ledger for the month, with transfers left out', function () {
    $figures = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-10-01'));
    enterAs($this->workspace, $this->workspace->owner);
    $summary = TransactionFilters::fromArray(['month' => '2026-10'])->summary($this->workspace);

    expect((string) $figures['income']['value']->getAmount())->toBe('41215.00')
        ->and((string) $figures['expenses']['value']->getAmount())->toBe('22740.00')
        ->and($figures['income']['value']->isEqualTo($summary['income']))->toBeTrue()
        ->and($figures['expenses']['value']->isEqualTo($summary['expenses']))->toBeTrue()
        ->and((string) $figures['month_net']->getAmount())->toBe('18475.00');
});

it('stays equal to the list after a correction and a deletion', function () {
    $groceries = Transaction::query()->withoutGlobalScopes()->where('amount_minor', 564_000)->sole();
    app(CorrectTransaction::class)->handle($groceries, new TransactionData(TransactionKind::Expense, CarbonImmutable::parse('2026-10-12'), Money::of('5000', 'EGP'), $this->nbe, category($this->workspace, 'groceries')), 1);
    app(DeleteTransaction::class)->handle(Transaction::query()->withoutGlobalScopes()->where('amount_minor', 50_000)->sole(), 1);

    $figures = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-10-01'));
    enterAs($this->workspace, $this->workspace->owner);

    expect($figures['expenses']['value']->isEqualTo(TransactionFilters::fromArray(['month' => '2026-10'])->summary($this->workspace)['expenses']))->toBeTrue()
        ->and((string) $figures['expenses']['value']->getAmount())->toBe('21600.00');
});

it('compares with the previous month and leaves the percentage out when it was zero', function () {
    $october = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-10-01'));
    $august = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-08-01'));

    expect($october['income']['change_percent'])->toBe(6)
        ->and($october['expenses']['change_percent'])->toBe(2)
        ->and($august['income']['change_percent'])->toBeNull();
});

it('draws six months and rolls sub-categories into the top five', function () {
    $figures = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-10-01'));

    expect(array_map(fn ($point) => $point['month']->format('Y-m'), $figures['chart']))->toBe(['2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'])
        ->and((string) $figures['chart'][4]['income']->getAmount())->toBe('38900.00')
        ->and(array_map(fn ($row) => [$row['category']->system_key, (string) $row['value']->getAmount()], $figures['top_categories']))->toBe([
            ['housing', '8200.00'],
            ['groceries', '5640.00'],
            ['restaurants', '3400.00'],
            ['transport', '2900.00'],
            ['education', '2100.00'],
        ])
        ->and($figures['savings_rate_percent'])->toBe('44.8')
        ->and((string) $figures['average_expenses_6m']->getAmount())->toBe('7490.00');
});

it('uses the selected month for every month-based figure', function () {
    $september = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-09-01'));

    expect((string) $september['income']['value']->getAmount())->toBe('38900.00')
        ->and((string) $september['expenses']['value']->getAmount())->toBe('22200.00')
        ->and($september['top_categories'][0]['category']->system_key)->toBe('housing')
        ->and(end($september['chart'])['month']->format('Y-m'))->toBe('2026-09');
});

it('names accounts left out for a missing rate', function () {
    $sar = MoneyAccount::factory()->for($this->workspace)->cash()->inCurrency('SAR')->create();

    $figures = DashboardFigures::for($this->workspace, CarbonImmutable::parse('2026-10-01'));

    expect($figures['available']['excluded']->sole()->account->is($sar))->toBeTrue()
        ->and($figures['net_worth']['excludes_missing_rate']->pluck('account.id')->all())->toBe([$sar->id]);
});
