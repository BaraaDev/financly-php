<?php

namespace App\Livewire\Accounts;

use App\Actions\Accounts\CreateMoneyAccount;
use App\Actions\Accounts\UpdateMoneyAccount;
use App\Enums\MoneyAccountKind;
use App\Ledger\Exceptions\LedgerException;
use App\Livewire\Forms\MoneyAccountForm;
use App\Models\Currency;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Add or edit a money account in a dialog (artboards 28 and 34). Opened with the "open-account-form" event.
 */
class Form extends Component
{
    public Workspace $workspace;

    public MoneyAccountForm $form;

    /**
     * The form, and the currencies it lists, render only after the dialog is first opened.
     */
    public bool $opened = false;

    #[On('open-account-form')]
    public function open(?string $account = null): void
    {
        $this->form->reset();
        $this->resetErrorBag();

        if ($account !== null) {
            $model = MoneyAccount::query()->where('ulid', $account)->firstOrFail();
            $this->authorize('update', $model);
            $this->form->fillFrom($model);
        } else {
            $this->authorize('create', MoneyAccount::class);
            $this->form->currency = $this->workspace->base_currency;
        }

        $this->opened = true;
        $this->dispatch('open-dialog', 'account-form');
    }

    public function save(CreateMoneyAccount $createMoneyAccount, UpdateMoneyAccount $updateMoneyAccount): void
    {
        $account = $this->form->editingId ? MoneyAccount::query()->findOrFail($this->form->editingId) : null;
        $this->authorize($account ? 'update' : 'create', $account ?? MoneyAccount::class);

        $this->form->validate();

        try {
            if ($account !== null) {
                $updateMoneyAccount->handle($account, $this->form->payload());
            } else {
                $account = $createMoneyAccount->handle($this->workspace, $this->form->payload(), Auth::user());
            }
        } catch (LedgerException $exception) {
            $this->addError('form.opening_balance', $exception->getMessage());

            return;
        }

        $this->form->reset();
        $this->dispatch('close-dialog');
        $this->dispatch('account-saved', account: $account->ulid);
        $this->dispatch('toast', message: __('accounts.saved'));
    }

    /**
     * @return Collection<int, Currency>
     */
    #[Computed]
    public function currencies(): Collection
    {
        return Currency::query()->orderByRaw('code = ? desc', [$this->workspace->base_currency])->orderBy('code')->get();
    }

    public function render(): View
    {
        return view('livewire.accounts.form', [
            'kinds' => MoneyAccountKind::cases(),
        ]);
    }
}
