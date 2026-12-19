<?php

namespace App\Support\Finance;

use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\RatePeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How a debt charges interest: a percentage per month or year (simple or on the reducing balance), or a fixed amount (FR-005).
 */
final readonly class InterestTerms
{
    public function __construct(
        public InterestModel $model,
        public ?InterestMethod $method = null,
        public ?RatePeriod $ratePeriod = null,
        public ?BigDecimal $ratePercent = null,
        public ?int $fixedAmountMinor = null,
    ) {}

    public static function none(): self
    {
        return new self(InterestModel::None);
    }

    public static function rate(string|float|int $percent, RatePeriod $period, InterestMethod $method): self
    {
        return new self(InterestModel::Rate, $method, $period, BigDecimal::of($percent));
    }

    public static function fixed(int $amountMinor): self
    {
        return new self(InterestModel::FixedAmount, fixedAmountMinor: $amountMinor);
    }

    /**
     * The rate for one installment period as a fraction: a yearly rate ÷ periods per year, a monthly rate × 12 ÷ periods per year.
     */
    public function periodicRate(InstallmentFrequency $frequency): BigDecimal
    {
        $yearly = $this->ratePeriod === RatePeriod::Monthly
            ? ($this->ratePercent ?? BigDecimal::zero())->multipliedBy(12)
            : ($this->ratePercent ?? BigDecimal::zero());

        return $yearly->dividedBy(100 * $frequency->periodsPerYear(), DebtSchedule::SCALE, RoundingMode::HalfEven);
    }
}
