<?php

namespace Database\Factories;

use App\Actions\Transactions\RecordTransaction;
use App\Enums\TransactionKind;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Workspace;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Every factory transaction is posted to the ledger by RecordTransaction, so test ledgers always balance.
 *
 * @extends Factory<Transaction>
 */
class TransactionFactory extends Factory
{
    /**
     * Define the model's default state: a 100.00 groceries expense from a new bank account.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'kind' => TransactionKind::Expense,
            'occurred_on' => '2026-10-15',
            'money_account_id' => fn (array $attributes): int => MoneyAccount::factory()->bank()->create(['workspace_id' => $attributes['workspace_id']])->id,
            'currency' => fn (array $attributes): string => MoneyAccount::query()->withoutGlobalScopes()->findOrFail($attributes['money_account_id'])->currency,
            'amount_minor' => 10_000,
            'category_id' => fn (array $attributes): ?int => $this->defaultCategory($attributes),
            'description' => fake()->words(2, true),
            'rate' => '1',
            'base_amount_minor' => 0,
            'base_currency' => fn (array $attributes): string => Workspace::query()->findOrFail($attributes['workspace_id'])->base_currency,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Transaction $transaction): void {
            app(RecordTransaction::class)->post($transaction, $transaction->creator);
        });
    }

    public function income(?string $categoryKey = 'salary'): static
    {
        return $this->state(fn (): array => [
            'kind' => TransactionKind::Income,
            'category_id' => fn (array $attributes): ?int => $this->categoryId($attributes['workspace_id'], $categoryKey),
        ]);
    }

    public function expense(?string $categoryKey = 'groceries'): static
    {
        return $this->state(fn (): array => [
            'kind' => TransactionKind::Expense,
            'category_id' => fn (array $attributes): ?int => $this->categoryId($attributes['workspace_id'], $categoryKey),
        ]);
    }

    public function transfer(MoneyAccount $to, ?string $toAmount = null): static
    {
        return $this->state(fn (): array => [
            'kind' => TransactionKind::Transfer,
            'category_id' => null,
            'to_money_account_id' => $to->id,
            'to_currency' => $to->currency,
            'to_amount_minor' => $toAmount !== null
                ? Money::of($toAmount, $to->currency)->getMinorAmount()->toInt()
                : fn (array $attributes): int => $attributes['amount_minor'],
        ]);
    }

    public function from(MoneyAccount $account): static
    {
        return $this->state(fn (): array => [
            'workspace_id' => $account->workspace_id,
            'money_account_id' => $account->id,
            'currency' => $account->currency,
        ]);
    }

    public function amount(string $amount): static
    {
        return $this->state(fn (array $attributes): array => [
            'amount_minor' => Money::of($amount, is_string($attributes['currency']) ? $attributes['currency'] : 'EGP')->getMinorAmount()->toInt(),
        ]);
    }

    public function on(string $date): static
    {
        return $this->state(fn (): array => ['occurred_on' => $date]);
    }

    public function in(Category $category): static
    {
        return $this->state(fn (): array => ['category_id' => $category->id, 'kind' => TransactionKind::from($category->kind->value)]);
    }

    public function withParty(?Party $party = null): static
    {
        return $this->state(fn (): array => [
            'party_id' => $party?->id ?? fn (array $attributes): int => Party::factory()->create(['workspace_id' => $attributes['workspace_id']])->id,
        ]);
    }

    public function recurring(RecurringRule $rule): static
    {
        return $this->state(fn (): array => ['recurring_rule_id' => $rule->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function defaultCategory(array $attributes): ?int
    {
        $kind = $attributes['kind'] instanceof TransactionKind ? $attributes['kind'] : TransactionKind::from($attributes['kind']);

        return match ($kind) {
            TransactionKind::Income => $this->categoryId($attributes['workspace_id'], 'salary'),
            TransactionKind::Expense => $this->categoryId($attributes['workspace_id'], 'groceries'),
            TransactionKind::Transfer => null,
        };
    }

    private function categoryId(int $workspaceId, ?string $key): ?int
    {
        return $key === null ? null : Category::query()->withoutGlobalScopes()->where('workspace_id', $workspaceId)->where('system_key', $key)->value('id');
    }
}
