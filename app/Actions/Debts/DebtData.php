<?php

namespace App\Actions\Debts;

use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\RatePeriod;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Support\Finance\DebtSchedule;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Validated input for recording a debt, with references resolved to models.
 */
final readonly class DebtData
{
    /**
     * @param  list<array{due_on: CarbonImmutable, principal_minor: int, interest_minor: int}>|null  $schedule  rows the user edited, or null to generate them
     */
    public function __construct(
        public DebtDirection $direction,
        public Party $party,
        public string $title,
        public Money $principal,
        public CarbonImmutable $startedOn,
        public DebtOrigin $origin,
        public int $installmentsCount = 1,
        public ?InstallmentFrequency $frequency = null,
        public ?CarbonImmutable $firstDueOn = null,
        public ?InterestTerms $interest = null,
        public ?MoneyAccount $moneyAccount = null,
        public ?Money $accountAmount = null,
        public ?CarbonImmutable $dueOn = null,
        public ?string $reason = null,
        public ?string $repaymentMethod = null,
        public ?string $notes = null,
        public ?array $schedule = null,
    ) {}

    /**
     * Build from validated input that references records by ulid (Form Requests and the Livewire form).
     *
     * @param  array<string, mixed>  $input
     */
    public static function fromInput(array $input): self
    {
        $origin = DebtOrigin::from($input['origin']);
        $account = $origin === DebtOrigin::AccountMovement
            ? MoneyAccount::query()->where('ulid', $input['money_account'])->firstOrFail()
            : null;
        $currency = $input['currency'];
        $count = (int) ($input['installments_count'] ?? 1);
        $interest = self::interestFromInput($input, $currency);

        $schedule = null;

        if (! empty($input['schedule'])) {
            $schedule = array_map(fn (array $row): array => [
                'due_on' => CarbonImmutable::parse($row['due_on']),
                'principal_minor' => Money::of(self::plain($row['principal']), $currency)->getMinorAmount()->toInt(),
                'interest_minor' => Money::of(self::plain($row['interest'] ?? 0), $currency)->getMinorAmount()->toInt(),
            ], array_values($input['schedule']));
        }

        return new self(
            direction: DebtDirection::from($input['direction']),
            party: Party::query()->where('ulid', $input['party'])->firstOrFail(),
            title: trim($input['title']),
            principal: Money::of(self::plain($input['amount']), $currency),
            startedOn: CarbonImmutable::parse($input['started_on']),
            origin: $origin,
            installmentsCount: $count,
            frequency: $count > 1 ? InstallmentFrequency::from($input['frequency']) : null,
            firstDueOn: filled($input['first_due_on'] ?? null) ? CarbonImmutable::parse($input['first_due_on']) : null,
            interest: $interest,
            moneyAccount: $account,
            accountAmount: $account !== null && $account->currency !== $currency && filled($input['account_amount'] ?? null)
                ? Money::of(self::plain($input['account_amount']), $account->currency)
                : null,
            dueOn: filled($input['due_on'] ?? null) ? CarbonImmutable::parse($input['due_on']) : null,
            reason: filled($input['reason'] ?? null) ? trim($input['reason']) : null,
            repaymentMethod: filled($input['repayment_method'] ?? null) ? trim($input['repayment_method']) : null,
            notes: filled($input['notes'] ?? null) ? $input['notes'] : null,
            schedule: $schedule,
        );
    }

    /**
     * The installments to store: the edited rows, or a generated schedule.
     *
     * @return list<array{sequence: int, due_on: CarbonImmutable, principal_minor: int, interest_minor: int}>
     */
    public function installments(): array
    {
        if ($this->schedule !== null) {
            return array_map(fn (int $index): array => ['sequence' => $index + 1, ...$this->schedule[$index]], array_keys($this->schedule));
        }

        return DebtSchedule::generate(
            $this->principal,
            $this->installmentsCount,
            $this->frequency,
            $this->firstDueOn ?? $this->dueOn ?? $this->startedOn->addMonthNoOverflow(),
            $this->interest,
        );
    }

    /**
     * The attributes this input sets on a debt row.
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        $interest = $this->interest ?? InterestTerms::none();

        return [
            'direction' => $this->direction,
            'party_id' => $this->party->id,
            'title' => $this->title,
            'principal_minor' => $this->principal->getMinorAmount()->toInt(),
            'currency' => $this->principal->getCurrency()->getCurrencyCode(),
            'started_on' => $this->startedOn->toDateString(),
            'due_on' => $this->dueOn?->toDateString(),
            'reason' => $this->reason,
            'repayment_method' => $this->repaymentMethod,
            'notes' => $this->notes,
            'origin' => $this->origin,
            'money_account_id' => $this->moneyAccount?->id,
            'account_amount_minor' => $this->accountAmount?->getMinorAmount()->toInt(),
            'interest_model' => $interest->model,
            'interest_method' => $interest->method,
            'rate_period' => $interest->ratePeriod,
            'interest_rate' => $interest->ratePercent !== null ? (string) $interest->ratePercent : null,
            'interest_amount_minor' => $interest->fixedAmountMinor,
            'frequency' => $this->frequency,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function interestFromInput(array $input, string $currency): InterestTerms
    {
        return match (InterestModel::from($input['interest_model'] ?? InterestModel::None->value)) {
            InterestModel::None => InterestTerms::none(),
            InterestModel::Rate => InterestTerms::rate(
                self::plain($input['interest_rate']),
                RatePeriod::from($input['rate_period'] ?? RatePeriod::Yearly->value),
                InterestMethod::from($input['interest_method'] ?? InterestMethod::Simple->value),
            ),
            InterestModel::FixedAmount => InterestTerms::fixed(Money::of(self::plain($input['interest_amount']), $currency)->getMinorAmount()->toInt()),
        };
    }

    public static function plain(string|int|float $amount): string
    {
        return str_replace([',', ' ', '٬'], '', (string) $amount);
    }
}
