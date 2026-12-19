<?php

namespace App\Livewire\Debts;

use App\Actions\Debts\DebtData;
use App\Actions\Debts\RescheduleDebt;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\RatePeriod;
use App\Http\Requests\Debts\RescheduleDebtRequest;
use App\Models\Debt;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Spread what is left of a debt over a new schedule, optionally with new interest (US5).
 */
class RescheduleForm extends Component
{
    public Workspace $workspace;

    public Debt $debt;

    public int $installments_count = 1;

    public string $frequency = 'monthly';

    public string $first_due_on = '';

    public bool $changeInterest = false;

    public string $interest_model = 'none';

    public string $interest_rate = '';

    public string $rate_period = 'yearly';

    public string $interest_method = 'reducing_balance';

    public string $interest_amount = '';

    #[On('open-debt-reschedule')]
    public function open(): void
    {
        $this->authorize('pay', $this->debt);
        $this->resetErrorBag();
        $this->debt->refresh();

        $open = $this->debt->installments->filter(fn ($installment) => $installment->remainingMinor() > 0)->count();
        $this->installments_count = max(1, $open);
        $this->frequency = $this->debt->frequency?->value ?? InstallmentFrequency::Monthly->value;
        $this->first_due_on = Clock::today()->addMonthNoOverflow()->toDateString();
        $this->changeInterest = false;
        $this->interest_model = $this->debt->interest_model?->value ?? InterestModel::None->value;

        $this->dispatch('open-dialog', 'debt-reschedule');
    }

    public function save(RescheduleDebt $rescheduleDebt): void
    {
        $this->authorize('pay', $this->debt);
        $input = [...$this->all(), 'interest_model' => $this->changeInterest ? $this->interest_model : null];
        $this->validate(RescheduleDebtRequest::rulesFor($input, $this->debt->currency));

        $rescheduleDebt->handle(
            $this->debt,
            $this->installments_count,
            $this->installments_count > 1 ? InstallmentFrequency::from($this->frequency) : null,
            CarbonImmutable::parse($this->first_due_on),
            $this->changeInterest ? $this->interestTerms() : $this->debt->interestTerms(),
        );

        $this->dispatch('close-dialog');
        $this->dispatch('debt-saved', debt: $this->debt->ulid);
        $this->dispatch('toast', message: __('debts.reschedule.saved'));
    }

    private function interestTerms(): InterestTerms
    {
        return match (InterestModel::from($this->interest_model)) {
            InterestModel::None => InterestTerms::none(),
            InterestModel::Rate => InterestTerms::rate(DebtData::plain($this->interest_rate), RatePeriod::from($this->rate_period), InterestMethod::from($this->interest_method)),
            InterestModel::FixedAmount => InterestTerms::fixed(Money::of(DebtData::plain($this->interest_amount), $this->debt->currency)->getMinorAmount()->toInt()),
        };
    }

    public function render(): View
    {
        return view('livewire.debts.reschedule-form', [
            'frequencies' => InstallmentFrequency::cases(),
            'models' => InterestModel::cases(),
            'periods' => RatePeriod::cases(),
            'methods' => InterestMethod::cases(),
        ]);
    }
}
