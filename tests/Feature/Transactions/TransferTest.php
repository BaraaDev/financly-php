<?php

use App\Actions\Transactions\DeleteTransaction;
use App\Enums\TransactionKind;
use App\Ledger\LedgerPoster;
use App\Livewire\Transactions\Form;
use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;
use App\Support\Finance\DashboardFigures;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('moves balances between accounts without touching month income or expenses, even across currencies', function () {
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('20000')->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('1000')->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-01')->create();
    record($usd, TransactionKind::Income, '200', category($workspace, 'freelance'), '2026-10-01');
    record($cib, TransactionKind::Expense, '400', category($workspace, 'groceries'), '2026-10-02');
    $before = DashboardFigures::for($workspace, CarbonImmutable::parse('2026-10-01'));

    record($cib, TransactionKind::Transfer, '5000', to: $nbe, date: '2026-10-29');
    record($usd, TransactionKind::Transfer, '100', to: $nbe, toAmount: '4850', date: '2026-10-29');

    $balances = AccountBalances::for($workspace)->all();
    $after = DashboardFigures::for($workspace, CarbonImmutable::parse('2026-10-01'));
    $trial = app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-10-31'));

    expect((string) $balances[$cib->id]->balance->getAmount())->toBe('14600.00')
        ->and((string) $balances[$nbe->id]->balance->getAmount())->toBe('10850.00')
        ->and((string) $balances[$usd->id]->balance->getAmount())->toBe('100.00')
        ->and($after['income']['value']->isEqualTo($before['income']['value']))->toBeTrue()
        ->and($after['expenses']['value']->isEqualTo($before['expenses']['value']))->toBeTrue()
        ->and($trial->balanceOf(ledgerAccount($workspace, 'fx_gain_loss'))->isZero())->toBeTrue();
});

it('shows the implied rate in the form and refuses the same account on both sides', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('47.67', '2026-10-30')->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->withOpeningBalance('1200')->openedOn('2026-10-30')->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    enterAs($workspace, $workspace->owner);

    Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
        ->call('open', 'transfer', null, $usd->ulid)
        ->set('form.amount', '100')
        ->set('form.to_money_account', $usd->ulid)
        ->call('save')
        ->assertHasErrors('form.to_money_account')
        ->set('form.to_money_account', $nbe->ulid)
        ->set('form.to_amount', '4850')
        ->assertSee('السعر الضمني 48.5')
        ->call('save')
        ->assertHasNoErrors();

    expect(Transaction::query()->sole())->to_amount_minor->toBe(485_000)->category_id->toBeNull();
});

it('refuses an archived destination or one from another workspace', function () {
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->create();
    $archived = MoneyAccount::factory()->for($workspace)->bank()->archived()->create();
    $foreign = MoneyAccount::factory()->for(Workspace::factory()->personal())->bank()->create();
    enterAs($workspace, $workspace->owner);

    foreach ([$archived, $foreign] as $destination) {
        Livewire::actingAs($workspace->owner)->test(Form::class, ['workspace' => $workspace])
            ->call('open', 'transfer', null, $cib->ulid)
            ->set('form.amount', '100')
            ->set('form.to_money_account', $destination->ulid)
            ->call('save')
            ->assertHasErrors('form.to_money_account');
    }

    expect(Transaction::query()->count())->toBe(0);
});

it('reverses both legs when a transfer is deleted', function () {
    $workspace = Workspace::factory()->personal()->create();
    $cib = MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('20000')->create();
    $nbe = MoneyAccount::factory()->for($workspace)->bank()->create();
    $transfer = record($cib, TransactionKind::Transfer, '5000', to: $nbe);

    app(DeleteTransaction::class)->handle($transfer, 1);
    $balances = AccountBalances::for($workspace)->all();

    expect((string) $balances[$cib->id]->balance->getAmount())->toBe('20000.00')
        ->and($balances[$nbe->id]->balance->isZero())->toBeTrue();
});
