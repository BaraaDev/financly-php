<?php

namespace Database\Factories;

use App\Actions\Accounts\CreateMoneyAccount;
use App\Enums\MoneyAccountKind;
use App\Ledger\ChartOfAccounts\SubAccounts;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MoneyAccount>
 */
class MoneyAccountFactory extends Factory
{
    /**
     * Define the model's default state. The ledger sub-account is created like the real action does.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'kind' => MoneyAccountKind::Bank,
            'name' => 'حساب '.fake()->unique()->word(),
            'currency' => 'EGP',
            'ledger_account_id' => function (array $attributes): int {
                $kind = $attributes['kind'] instanceof MoneyAccountKind ? $attributes['kind'] : MoneyAccountKind::from($attributes['kind']);
                $group = LedgerAccount::query()
                    ->withoutGlobalScope('workspace')
                    ->where('workspace_id', $attributes['workspace_id'])
                    ->where('system_key', $kind->groupKey())
                    ->sole();

                return SubAccounts::create($group, $attributes['name'], $attributes['name'], $attributes['currency'])->id;
            },
            'opening_balance_minor' => 0,
            'opened_on' => '2026-10-01',
        ];
    }

    /**
     * A non-zero opening balance is posted to the ledger, as CreateMoneyAccount does.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (MoneyAccount $account): void {
            app(CreateMoneyAccount::class)->postOpeningBalance($account);
        });
    }

    public function cash(): static
    {
        return $this->state(fn (): array => ['kind' => MoneyAccountKind::Cash]);
    }

    public function bank(): static
    {
        return $this->state(fn (): array => ['kind' => MoneyAccountKind::Bank]);
    }

    public function ewallet(): static
    {
        return $this->state(fn (): array => ['kind' => MoneyAccountKind::EWallet]);
    }

    public function card(): static
    {
        return $this->state(fn (): array => ['kind' => MoneyAccountKind::Card]);
    }

    public function savings(): static
    {
        return $this->state(fn (): array => ['kind' => MoneyAccountKind::Savings]);
    }

    public function inCurrency(string $currency): static
    {
        return $this->state(fn (): array => ['currency' => $currency]);
    }

    public function withOpeningBalance(string $amount): static
    {
        return $this->state(fn (array $attributes): array => [
            'opening_balance_minor' => Money::of($amount, $attributes['currency'])->getMinorAmount()->toInt(),
        ]);
    }

    public function lowBalance(string $amount): static
    {
        return $this->state(fn (array $attributes): array => [
            'low_balance_minor' => Money::of($amount, $attributes['currency'])->getMinorAmount()->toInt(),
        ]);
    }

    public function openedOn(string $date): static
    {
        return $this->state(fn (): array => ['opened_on' => $date]);
    }

    public function archived(): static
    {
        return $this->state(fn (): array => ['archived_at' => now()]);
    }
}
