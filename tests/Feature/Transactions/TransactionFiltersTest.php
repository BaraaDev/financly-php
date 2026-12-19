<?php

use App\Actions\Transactions\DeleteTransaction;
use App\Enums\TransactionKind;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\TransactionFilters;

beforeEach(function () {
    $this->workspace = Workspace::factory()->personal()->create();
    enterAs($this->workspace, $this->workspace->owner);
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('50000')->create(['name' => 'NBE']);
    $this->cib = MoneyAccount::factory()->for($this->workspace)->bank()->create(['name' => 'CIB']);
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);
    $this->fuel = Category::factory()->subOf(category($this->workspace, 'transport'))->create(['name_ar' => 'وقود', 'name_en' => 'Fuel']);

    $this->supermarket = record($this->nbe, TransactionKind::Expense, '1240', category($this->workspace, 'groceries'), '2026-10-30', description: 'سوبر ماركت');
    $this->lunch = Transaction::factory()->from($this->nbe)->in(category($this->workspace, 'restaurants'))->withParty($this->ahmed)->amount('860')->on('2026-10-30')->create(['description' => 'مطعم · غداء عمل']);
    $this->salary = record($this->cib, TransactionKind::Income, '32000', category($this->workspace, 'salary'), '2026-10-28', description: 'راتب أكتوبر');
    $this->transfer = record($this->cib, TransactionKind::Transfer, '10000', to: $this->nbe, date: '2026-10-29');
    $this->petrol = record($this->cib, TransactionKind::Expense, '300', $this->fuel, '2026-10-12', description: 'بنزين');
    $this->september = record($this->nbe, TransactionKind::Expense, '500', category($this->workspace, 'groceries'), '2026-09-20');
});

function filtered(array $input): array
{
    return TransactionFilters::fromArray($input)->query()->orderBy('id')->pluck('description')->all();
}

it('filters by period, kind, account (either side), category with its sub-categories, and party', function () {
    expect(filtered(['month' => '2026-10']))->toHaveCount(5)
        ->and(filtered(['month' => '2026-10', 'kind' => 'expense']))->toBe(['سوبر ماركت', 'مطعم · غداء عمل', 'بنزين'])
        ->and(filtered(['month' => '2026-10', 'account' => $this->cib->ulid]))->toHaveCount(3)
        ->and(filtered(['month' => '2026-10', 'account' => $this->nbe->ulid]))->toHaveCount(3)
        ->and(filtered(['category' => category($this->workspace, 'transport')->ulid]))->toBe(['بنزين'])
        ->and(filtered(['party' => $this->ahmed->ulid]))->toBe(['مطعم · غداء عمل']);
});

it('filters recurring entries and entries with attachments', function () {
    $rule = RecurringRule::factory()->for($this->workspace)->create();
    $this->salary->update(['recurring_rule_id' => $rule->id]);
    $this->supermarket->update(['attachments_count' => 1]);

    expect(filtered(['recurring' => true]))->toBe(['راتب أكتوبر'])
        ->and(filtered(['attachments' => true]))->toBe(['سوبر ماركت']);
});

it('searches descriptions, people and exact amounts', function () {
    expect(filtered(['q' => 'سوبر']))->toBe(['سوبر ماركت'])
        ->and(filtered(['q' => 'احمد']))->toBe(['مطعم · غداء عمل'])
        ->and(filtered(['q' => '1240']))->toBe(['سوبر ماركت'])
        ->and(filtered(['q' => '1,240.00']))->toBe(['سوبر ماركت']);
});

it('leaves deleted transactions out', function () {
    app(DeleteTransaction::class)->handle($this->supermarket, 1);

    expect(filtered(['month' => '2026-10', 'kind' => 'expense']))->not->toContain('سوبر ماركت');
});

it('sums income, expenses, net and transfers in the base currency, and counts every kind', function () {
    $filters = TransactionFilters::fromArray(['month' => '2026-10', 'kind' => 'expense']);
    $summary = TransactionFilters::fromArray(['month' => '2026-10'])->summary($this->workspace);

    expect((string) $summary['income']->getAmount())->toBe('32000.00')
        ->and((string) $summary['expenses']->getAmount())->toBe('2400.00')
        ->and((string) $summary['net']->getAmount())->toBe('29600.00')
        ->and((string) $summary['transfers']->getAmount())->toBe('10000.00')
        ->and($filters->counts($this->workspace))->toBe(['all' => 5, 'income' => 1, 'expense' => 3, 'transfer' => 1]);
});

it('gives each day its net, ignoring transfers', function () {
    $nets = TransactionFilters::fromArray(['month' => '2026-10'])->dayNets($this->workspace, ['2026-10-30', '2026-10-29', '2026-10-28']);

    expect((string) $nets['2026-10-30']->getAmount())->toBe('-2100.00')
        ->and((string) $nets['2026-10-29']->getAmount())->toBe('0.00')
        ->and((string) $nets['2026-10-28']->getAmount())->toBe('32000.00');
});
