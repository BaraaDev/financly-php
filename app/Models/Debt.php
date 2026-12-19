<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\DebtPaymentKind;
use App\Enums\DebtStatus;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\RatePeriod;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Finance\Clock;
use App\Support\Finance\InterestTerms;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Database\Factories\DebtFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money owed to me or by me, with its installment schedule. Always written through App\Actions\Debts (specs/007 contracts/posting-rules.md).
 * Statuses are derived from dates and amounts when read, so "overdue" is right on the first day (research R5).
 */
#[Fillable([
    'workspace_id', 'direction', 'party_id', 'title', 'principal_minor', 'currency', 'started_on', 'due_on', 'reason',
    'repayment_method', 'notes', 'origin', 'money_account_id', 'account_amount_minor', 'interest_model', 'interest_method',
    'rate_period', 'interest_rate', 'interest_amount_minor', 'frequency', 'journal_entry_id', 'closed_reason', 'closed_at',
    'client_request_id', 'created_by',
])]
class Debt extends Model
{
    /** @use HasFactory<DebtFactory> */
    use Auditable, BelongsToWorkspace, HasFactory, HasUlids, SoftDeletes;

    public const DUE_SOON_DAYS = 7;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'direction' => DebtDirection::class,
            'origin' => DebtOrigin::class,
            'interest_model' => InterestModel::class,
            'interest_method' => InterestMethod::class,
            'rate_period' => RatePeriod::class,
            'frequency' => InstallmentFrequency::class,
            'started_on' => 'immutable_date',
            'due_on' => 'immutable_date',
            'closed_at' => 'immutable_datetime',
            'principal' => MoneyCast::class.':principal_minor,currency',
            'interest_amount' => MoneyCast::class.':interest_amount_minor,currency',
            'interest_rate' => 'decimal:6',
        ];
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /**
     * @return BelongsTo<MoneyAccount, $this>
     */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /**
     * The opening entry.
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * The current schedule: installments replaced by a reschedule are left out.
     *
     * @return HasMany<DebtInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(DebtInstallment::class)->whereNull('rescheduled_at')->orderBy('sequence');
    }

    /**
     * Every installment ever scheduled, replaced ones included.
     *
     * @return HasMany<DebtInstallment, $this>
     */
    public function allInstallments(): HasMany
    {
        return $this->hasMany(DebtInstallment::class)->orderBy('due_on')->orderBy('id');
    }

    /**
     * @return HasMany<DebtPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(DebtPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /**
     * @return HasMany<DebtFollowUp, $this>
     */
    public function followUps(): HasMany
    {
        return $this->hasMany(DebtFollowUp::class)->latest('id');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    /**
     * Every entry this debt caused: the opening and its reversal, oldest first. Payment entries belong to their payments.
     *
     * @return MorphMany<JournalEntry, $this>
     */
    public function entries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source')->orderBy('number');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isClosed(): bool
    {
        return $this->closed_reason !== null;
    }

    public function hasInterest(): bool
    {
        return $this->interest_model !== null && $this->interest_model !== InterestModel::None;
    }

    public function interestTerms(): InterestTerms
    {
        return new InterestTerms(
            $this->interest_model ?? InterestModel::None,
            $this->interest_method,
            $this->rate_period,
            $this->interest_rate !== null ? BigDecimal::of($this->interest_rate) : null,
            $this->interest_amount_minor,
        );
    }

    public function interestTotal(): Money
    {
        return $this->sumOfActive(fn (DebtInstallment $installment): int => $installment->interest_minor);
    }

    /**
     * What is still owed, principal and interest, on the current schedule.
     */
    public function remaining(): Money
    {
        return $this->sumOfActive(fn (DebtInstallment $installment): int => $installment->remainingMinor());
    }

    /**
     * Principal still owed: what the ledger's receivables or payables hold for this debt (SC-002).
     */
    public function remainingPrincipal(): Money
    {
        return $this->sumOfActive(fn (DebtInstallment $installment): int => $installment->remainingPrincipalMinor());
    }

    /**
     * Money actually received or paid, interest included; forgiveness is not counted.
     */
    public function paid(): Money
    {
        $minor = $this->payments->where('kind', DebtPaymentKind::Payment)->sum('amount_minor');

        return Money::ofMinor($minor, $this->currency);
    }

    public function nextInstallment(): ?DebtInstallment
    {
        return $this->installments->first(fn (DebtInstallment $installment): bool => $installment->remainingMinor() > 0);
    }

    public function status(?CarbonImmutable $today = null): DebtStatus
    {
        $today ??= Clock::today();

        return match (true) {
            $this->closed_reason === 'written_off' => DebtStatus::WrittenOff,
            $this->closed_reason === 'settled' => DebtStatus::Settled,
            $this->remaining()->isZero() => DebtStatus::Paid,
            $this->installments->contains(fn (DebtInstallment $installment): bool => $installment->isOverdue($today)) => DebtStatus::Overdue,
            $this->payments->contains('kind', DebtPaymentKind::Payment) => DebtStatus::PartiallyPaid,
            default => DebtStatus::Scheduled,
        };
    }

    /**
     * Days since the oldest unpaid installment fell due, or zero.
     */
    public function daysOverdue(?CarbonImmutable $today = null): int
    {
        $today ??= Clock::today();
        $oldest = $this->installments->first(fn (DebtInstallment $installment): bool => $installment->isOverdue($today));

        return $oldest === null ? 0 : Clock::daysBetween($oldest->due_on, $today);
    }

    /**
     * Share of the amount due that has been paid, 0–100.
     */
    public function progressPercent(): int
    {
        $total = $this->sumOfActive(fn (DebtInstallment $installment): int => $installment->principal_minor + $installment->interest_minor)
            ->plus($this->sumOfReplaced(fn (DebtInstallment $installment): int => $installment->paid_principal_minor + $installment->paid_interest_minor));
        $settled = $total->minus($this->remaining());

        return $total->isZero() ? 100 : (int) floor($settled->getMinorAmount()->toInt() * 100 / $total->getMinorAmount()->toInt());
    }

    public function nextFollowUpOn(): ?CarbonImmutable
    {
        return $this->followUps->first()?->next_follow_up_on;
    }

    /**
     * Whether the latest follow-up asked to follow up today or earlier, on a debt still open (spec 007 US6-AS2).
     */
    public function isFollowUpDue(?CarbonImmutable $today = null): bool
    {
        $next = $this->nextFollowUpOn();

        return $next !== null && ! $this->isClosed() && ! $this->remaining()->isZero() && Clock::daysBetween($next, $today ?? Clock::today()) >= 0;
    }

    /**
     * @param  callable(DebtInstallment): int  $minor
     */
    private function sumOfActive(callable $minor): Money
    {
        return Money::ofMinor($this->installments->sum($minor), $this->currency);
    }

    /**
     * @param  callable(DebtInstallment): int  $minor
     */
    private function sumOfReplaced(callable $minor): Money
    {
        return Money::ofMinor($this->allInstallments->whereNotNull('rescheduled_at')->sum($minor), $this->currency);
    }
}
