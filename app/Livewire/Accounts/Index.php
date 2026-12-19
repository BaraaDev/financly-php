<?php

namespace App\Livewire\Accounts;

use App\Actions\Accounts\ArchiveMoneyAccount;
use App\Actions\Accounts\DeleteMoneyAccount;
use App\Actions\Accounts\RestoreMoneyAccount;
use App\Exceptions\HasHistory;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\AccountBalance;
use App\Support\Finance\AccountBalances;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Money accounts grouped by kind, with the available total and a detail panel (artboard 28, US1).
 */
class Index extends Component
{
    public Workspace $workspace;

    #[Url]
    public ?string $account = null;

    #[Url]
    public bool $archived = false;

    public ?string $archiving = null;

    public function mount(): void
    {
        $this->authorize('viewAny', MoneyAccount::class);
    }

    public function create(): void
    {
        $this->dispatch('open-account-form');
    }

    public function edit(string $ulid): void
    {
        $this->dispatch('open-account-form', account: $ulid);
    }

    public function confirmArchive(string $ulid): void
    {
        $this->authorize('archive', $this->find($ulid));

        $this->archiving = $ulid;
        $this->dispatch('open-dialog', 'archive-account');
    }

    public function archive(ArchiveMoneyAccount $archiveMoneyAccount): void
    {
        $account = $this->find((string) $this->archiving);
        $this->authorize('archive', $account);

        $archiveMoneyAccount->handle($account, confirmNonZero: true);

        $this->archiving = null;
        $this->account = null;
        $this->refresh();
        $this->dispatch('close-dialog');
        $this->dispatch('toast', message: __('accounts.archived_toast'));
    }

    public function restore(string $ulid, RestoreMoneyAccount $restoreMoneyAccount): void
    {
        $account = $this->find($ulid);
        $this->authorize('archive', $account);

        $restoreMoneyAccount->handle($account);

        $this->refresh();
        $this->dispatch('toast', message: __('accounts.restored_toast'));
    }

    public function delete(string $ulid, DeleteMoneyAccount $deleteMoneyAccount): void
    {
        $account = $this->find($ulid);
        $this->authorize('delete', $account);

        try {
            $deleteMoneyAccount->handle($account);
        } catch (HasHistory $exception) {
            $this->addError('account', $exception->getMessage());

            return;
        }

        $this->account = null;
        $this->refresh();
        $this->dispatch('toast', message: __('accounts.deleted_toast'));
    }

    #[On('account-saved')]
    #[On('transaction-saved')]
    public function refresh(): void
    {
        unset($this->balances, $this->selected, $this->weeklyBalances, $this->recentTransactions);
    }

    /**
     * @return Collection<int, AccountBalance>
     */
    #[Computed]
    public function balances(): Collection
    {
        $accounts = MoneyAccount::query()
            ->when($this->archived, fn ($query) => $query->archived(), fn ($query) => $query->active())
            ->ordered()
            ->get();

        return AccountBalances::for($this->workspace)->of($accounts);
    }

    /**
     * @return array{value: Money, accounts: int, currencies: int, excluded: Collection<int, AccountBalance>}
     */
    #[Computed]
    public function available(): array
    {
        return AccountBalances::for($this->workspace)->available($this->archived ? collect() : $this->balances);
    }

    #[Computed]
    public function selected(): ?AccountBalance
    {
        return $this->balances->first(fn (AccountBalance $balance): bool => $balance->account->ulid === $this->account);
    }

    /**
     * @return list<array{ends_on: CarbonImmutable, balance: Money}>
     */
    #[Computed]
    public function weeklyBalances(): array
    {
        return $this->selected ? AccountBalances::for($this->workspace)->weeklyBalances($this->selected->account) : [];
    }

    /**
     * @return Collection<int, Transaction>
     */
    #[Computed]
    public function recentTransactions(): Collection
    {
        if ($this->selected === null) {
            return collect();
        }

        $id = $this->selected->account->id;

        return Transaction::query()
            ->where(fn ($query) => $query->where('money_account_id', $id)->orWhere('to_money_account_id', $id))
            ->latest('occurred_on')
            ->latest('id')
            ->limit(4)
            ->get();
    }

    private function find(string $ulid): MoneyAccount
    {
        return MoneyAccount::query()->where('ulid', $ulid)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.accounts.index', [
            'groups' => $this->balances
                ->groupBy(fn (AccountBalance $balance): string => $balance->account->kind->displayGroup())
                ->sortBy(fn (Collection $group, string $key): int => array_search($key, ['banks', 'wallets_cash', 'cards'], true)),
        ])->title(__('accounts.title'));
    }
}
