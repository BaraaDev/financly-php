<?php

namespace Database\Factories;

use App\Actions\Debts\WriteOffDebt;
use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\RatePeriod;
use App\Ledger\LedgerPoster;
use App\Ledger\Rules\DebtPostingRule;
use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\DebtSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Every factory debt gets a schedule and its opening entry, so test ledgers always balance.
 *
 * @extends Factory<Debt>
 */
class DebtFactory extends Factory
{
    /**
     * Define the model's default state: 12,000.00 owed to me, lent from a new bank account, due in one payment.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'direction' => DebtDirection::OwedToMe,
            'party_id' => fn (array $attributes): int => Party::factory()->create(['workspace_id' => $attributes['workspace_id']])->id,
            'title' => fake()->words(2, true),
            'principal_minor' => 1_200_000,
            'origin' => DebtOrigin::AccountMovement,
            'money_account_id' => fn (array $attributes): int => MoneyAccount::factory()->bank()->create(['workspace_id' => $attributes['workspace_id']])->id,
            'currency' => fn (array $attributes): string => $attributes['money_account_id'] !== null
                ? MoneyAccount::query()->withoutGlobalScopes()->findOrFail($attributes['money_account_id'])->currency
                : Workspace::query()->findOrFail($attributes['workspace_id'])->base_currency,
            'started_on' => '2026-08-20',
            'interest_model' => InterestModel::None,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Debt $debt): void {
            if (! $debt->allInstallments()->exists()) {
                self::schedule($debt, 1, null, $debt->due_on ?? $debt->started_on->addMonthNoOverflow());
            }

            $entry = app(LedgerPoster::class)->post(app(DebtPostingRule::class)->opening($debt->refresh(), $debt->creator));
            $debt->forceFill(['journal_entry_id' => $entry->id])->saveQuietly();
        });
    }

    public function owedToMe(): static
    {
        return $this->state(fn (): array => ['direction' => DebtDirection::OwedToMe]);
    }

    public function iOwe(): static
    {
        return $this->state(fn (): array => ['direction' => DebtDirection::IOwe]);
    }

    public function withInstallments(int $count = 6, string $frequency = 'monthly', string $firstDueOn = '2026-09-05'): static
    {
        return $this->state(fn (): array => ['frequency' => InstallmentFrequency::from($frequency)])
            ->afterCreating(function (Debt $debt) use ($count, $frequency, $firstDueOn): void {
                $debt->allInstallments()->delete();
                self::schedule($debt, $count, InstallmentFrequency::from($frequency), CarbonImmutable::parse($firstDueOn));
            });
    }

    public function withInterest(string|float $percent = 18, string $period = 'yearly', string $method = 'reducing_balance'): static
    {
        return $this->state(fn (): array => [
            'interest_model' => InterestModel::Rate,
            'interest_rate' => (string) $percent,
            'rate_period' => RatePeriod::from($period),
            'interest_method' => InterestMethod::from($method),
        ]);
    }

    public function fromAccount(MoneyAccount $account): static
    {
        return $this->state(fn (): array => [
            'workspace_id' => $account->workspace_id,
            'origin' => DebtOrigin::AccountMovement,
            'money_account_id' => $account->id,
            'currency' => $account->currency,
        ]);
    }

    public function existingBalance(): static
    {
        return $this->state(fn (): array => ['origin' => DebtOrigin::ExistingBalance, 'money_account_id' => null]);
    }

    public function writtenOff(string $on = '2026-10-01'): static
    {
        return $this->afterCreating(fn (Debt $debt) => app(WriteOffDebt::class)->handle($debt, CarbonImmutable::parse($on)));
    }

    /**
     * Replace the schedule with a generated one, using the debt's interest terms.
     */
    public static function schedule(Debt $debt, int $count, ?InstallmentFrequency $frequency, CarbonImmutable $firstDueOn): void
    {
        foreach (DebtSchedule::generate($debt->principal, $count, $frequency, $firstDueOn, $debt->interestTerms()) as $row) {
            $debt->allInstallments()->create([
                'sequence' => $row['sequence'],
                'due_on' => $row['due_on']->toDateString(),
                'principal_minor' => $row['principal_minor'],
                'interest_minor' => $row['interest_minor'],
            ]);
        }

        $debt->unsetRelation('installments')->unsetRelation('allInstallments');
    }
}
