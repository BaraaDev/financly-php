<?php

namespace App\Models;

use App\Enums\InstallmentStatus;
use App\Support\Finance\Clock;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One due amount of a debt. Paid and forgiven amounts are kept in step with the allocations of payments (research R4).
 */
#[Fillable([
    'debt_id', 'sequence', 'due_on', 'principal_minor', 'interest_minor', 'paid_principal_minor', 'paid_interest_minor',
    'forgiven_minor', 'forgiven_interest_minor', 'rescheduled_at',
])]
class DebtInstallment extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'rescheduled_at' => 'immutable_datetime',
            'principal_minor' => 'integer',
            'interest_minor' => 'integer',
            'paid_principal_minor' => 'integer',
            'paid_interest_minor' => 'integer',
            'forgiven_minor' => 'integer',
            'forgiven_interest_minor' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Debt, $this>
     */
    public function debt(): BelongsTo
    {
        return $this->belongsTo(Debt::class);
    }

    /**
     * @return HasMany<DebtPaymentAllocation, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(DebtPaymentAllocation::class);
    }

    public function remainingPrincipalMinor(): int
    {
        return $this->principal_minor - $this->paid_principal_minor - $this->forgiven_minor;
    }

    public function remainingInterestMinor(): int
    {
        return $this->interest_minor - $this->paid_interest_minor - $this->forgiven_interest_minor;
    }

    public function remainingMinor(): int
    {
        return $this->remainingPrincipalMinor() + $this->remainingInterestMinor();
    }

    public function amount(string $currency): Money
    {
        return Money::ofMinor($this->principal_minor + $this->interest_minor, $currency);
    }

    public function remaining(string $currency): Money
    {
        return Money::ofMinor($this->remainingMinor(), $currency);
    }

    public function paidMinor(): int
    {
        return $this->paid_principal_minor + $this->paid_interest_minor;
    }

    /**
     * Overdue from the day after the due date while anything is left (FR-011).
     */
    public function isOverdue(?CarbonImmutable $today = null): bool
    {
        $today ??= Clock::today();

        return $this->rescheduled_at === null
            && $this->remainingMinor() > 0
            && $this->due_on->toDateString() < $today->toDateString();
    }

    public function status(?CarbonImmutable $today = null): InstallmentStatus
    {
        $today ??= Clock::today();

        return match (true) {
            $this->rescheduled_at !== null => InstallmentStatus::Rescheduled,
            $this->remainingMinor() <= 0 && $this->paidMinor() === 0 && $this->forgiven_minor + $this->forgiven_interest_minor > 0 => InstallmentStatus::Forgiven,
            $this->remainingMinor() <= 0 => InstallmentStatus::Paid,
            $this->isOverdue($today) => InstallmentStatus::Overdue,
            $this->paidMinor() > 0 => InstallmentStatus::PartiallyPaid,
            $this->due_on->toDateString() <= $today->addDays(Debt::DUE_SOON_DAYS)->toDateString() => InstallmentStatus::DueSoon,
            default => InstallmentStatus::Scheduled,
        };
    }
}
