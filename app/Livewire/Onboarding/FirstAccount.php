<?php

namespace App\Livewire\Onboarding;

use App\Actions\Accounts\CreateMoneyAccount;
use App\Enums\MoneyAccountKind;
use App\Ledger\Exceptions\BaseCurrencyLocked;
use App\Ledger\Exceptions\LedgerException;
use App\Livewire\Forms\MoneyAccountForm;
use App\Models\Currency;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Money\MoneyFormatter;
use Brick\Math\Exception\MathException;
use Brick\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Onboarding: the base currency and the first account, with a live starting net worth (artboard 34, US8).
 */
class FirstAccount extends Component
{
    /**
     * Currency chips shown before "other currency" (artboard 34).
     *
     * @var list<string>
     */
    public const SUGGESTED_CURRENCIES = ['EGP', 'USD', 'SAR', 'EUR'];

    public Workspace $workspace;

    public MoneyAccountForm $form;

    public string $base_currency = 'EGP';

    public function mount(): void
    {
        $this->authorize('create', MoneyAccount::class);

        $this->base_currency = $this->workspace->base_currency;
        $this->form->kind = MoneyAccountKind::Bank->value;
        $this->form->currency = $this->base_currency;
    }

    public function updatedBaseCurrency(string $currency): void
    {
        $this->form->currency = $currency;
    }

    public function continue(CreateMoneyAccount $createMoneyAccount): void
    {
        $this->authorize('create', MoneyAccount::class);

        $this->validate(['base_currency' => ['required', 'string', 'size:3', 'exists:currencies,code']]);
        $this->form->currency = $this->base_currency;
        $this->form->validate();

        try {
            if ($this->workspace->base_currency !== $this->base_currency && Auth::user()->can('workspace.edit')) {
                $this->workspace->update(['base_currency' => $this->base_currency]);
            }

            $createMoneyAccount->handle($this->workspace, $this->form->payload(), Auth::user());
        } catch (BaseCurrencyLocked) {
            $this->addError('base_currency', __('accounts.onboarding.currency_locked'));

            return;
        } catch (LedgerException $exception) {
            $this->addError('form.opening_balance', $exception->getMessage());

            return;
        }

        $this->redirect(route('dashboard', $this->workspace), navigate: true);
    }

    public function skip(): void
    {
        session()->put('onboarding.skipped.'.$this->workspace->ulid, true);

        $this->redirect(route('dashboard', $this->workspace), navigate: true);
    }

    #[Computed]
    public function startingNetWorth(): string
    {
        try {
            $amount = Money::of(str_replace([',', ' '], '', $this->form->opening_balance ?: '0'), $this->base_currency);
        } catch (MathException|InvalidArgumentException) {
            $amount = Money::zero($this->base_currency);
        }

        return MoneyFormatter::wholeSigned($this->form->kind === MoneyAccountKind::Card->value ? $amount->negated() : $amount);
    }

    /**
     * @return Collection<int, Currency>
     */
    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()->orderBy('code')->get();
    }

    public function render(): View
    {
        return view('livewire.onboarding.first-account', [
            'kinds' => MoneyAccountKind::cases(),
            'locked' => $this->workspace->hasLedgerEntries(),
        ])->layoutData(['bare' => true])->title(__('accounts.onboarding.title'));
    }
}
