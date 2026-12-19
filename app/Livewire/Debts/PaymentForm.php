<?php

namespace App\Livewire\Debts;

use App\Actions\Debts\DebtData;
use App\Actions\Debts\RecordDebtPayment;
use App\Http\Requests\Debts\StoreDebtPaymentRequest;
use App\Ledger\Exceptions\LedgerException;
use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\PaymentAllocator;
use App\Support\Money\MoneyFormatter;
use Brick\Math\Exception\MathException;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Record collection" / "Record payment" dialog: money received or paid against a debt, split across installments (US2).
 */
class PaymentForm extends Component
{
    public Workspace $workspace;

    public Debt $debt;

    public string $amount = '';

    public string $paid_on = '';

    public string $money_account = '';

    public string $account_amount = '';

    public string $note = '';

    public string $client_request_id = '';

    public ?string $ledgerError = null;

    /**
     * The form, and the accounts it lists, render only after the dialog is first opened.
     */
    public bool $opened = false;

    #[On('open-debt-payment')]
    public function open(?string $debt = null): void
    {
        if ($debt !== null && $debt !== $this->debt->ulid) {
            return;
        }

        $this->authorize('pay', $this->debt);
        $this->resetErrorBag();
        $this->debt->refresh();

        $next = $this->debt->nextInstallment();
        $this->amount = $next ? MoneyFormatter::number($next->remaining($this->debt->currency)) : '';
        $this->paid_on = Clock::today()->toDateString();
        $this->money_account = (string) ($this->debt->moneyAccount?->isArchived() === false ? $this->debt->moneyAccount->ulid : $this->accounts->first()?->ulid);
        $this->account_amount = '';
        $this->note = '';
        $this->ledgerError = null;
        $this->client_request_id = (string) Str::uuid();
        $this->opened = true;

        $this->dispatch('open-dialog', 'debt-payment');
    }

    public function save(RecordDebtPayment $recordDebtPayment): void
    {
        $this->authorize('pay', $this->debt);
        $this->validate(StoreDebtPaymentRequest::rulesFor($this->debt, $this->all()));
        $this->ledgerError = null;

        $account = MoneyAccount::query()->where('ulid', $this->money_account)->firstOrFail();
        $amount = Money::of(DebtData::plain($this->amount), $this->debt->currency);

        try {
            $recordDebtPayment->handle(
                $this->debt,
                $amount,
                CarbonImmutable::parse($this->paid_on),
                $account,
                $account->currency !== $this->debt->currency ? Money::of(DebtData::plain($this->account_amount), $account->currency) : null,
                $this->note ?: null,
                Auth::user(),
                $this->client_request_id,
            );
        } catch (LedgerException $exception) {
            $this->ledgerError = $exception->getMessage();

            return;
        }

        $this->dispatch('close-dialog');
        $this->dispatch('debt-saved', debt: $this->debt->ulid);
        $this->dispatch('toast', message: __('debts.payment.saved', ['amount' => MoneyFormatter::number($amount).' '.MoneyFormatter::currencyLabel($this->debt->currency)]));
    }

    /**
     * @return Collection<int, MoneyAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return MoneyAccount::query()->active()->ordered()->get();
    }

    #[Computed]
    public function account(): ?MoneyAccount
    {
        return $this->accounts->firstWhere('ulid', $this->money_account);
    }

    /**
     * How the typed amount would be applied, installment by installment.
     *
     * @return list<array{number: int, principal: string, interest: string}>
     */
    #[Computed]
    public function split(): array
    {
        try {
            $minor = Money::of(DebtData::plain($this->amount), $this->debt->currency)->getMinorAmount()->toInt();
            $allocations = PaymentAllocator::allocate($this->debt->load('installments'), $minor);
        } catch (MathException|InvalidArgumentException|ValidationException) {
            return [];
        }

        return array_map(fn (array $allocation): array => [
            'number' => $allocation['installment']->sequence,
            'principal' => MoneyFormatter::number(Money::ofMinor($allocation['principal_minor'], $this->debt->currency)),
            'interest' => MoneyFormatter::number(Money::ofMinor($allocation['interest_minor'], $this->debt->currency)),
        ], $allocations);
    }

    public function render(): View
    {
        return view('livewire.debts.payment-form');
    }
}
