<?php

namespace App\Livewire\Transactions;

use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\TransactionFilters;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every money movement grouped by day, with filters, counts, a summary and export (artboard 14, US4).
 */
class Index extends Component
{
    use WithPagination;

    public Workspace $workspace;

    #[Url]
    public ?string $month = null;

    #[Url]
    public string $kind = '';

    #[Url]
    public string $account = '';

    #[Url]
    public string $category = '';

    #[Url]
    public string $party = '';

    #[Url]
    public bool $recurring = false;

    #[Url]
    public bool $attachments = false;

    #[Url]
    public string $q = '';

    public bool $showAdvanced = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Transaction::class);
        $this->month ??= Clock::today()->format('Y-m');
        $this->showAdvanced = $this->party !== '';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['month', 'kind', 'account', 'category', 'party', 'recurring', 'attachments', 'q'], true)) {
            $this->resetPage();
        }
    }

    public function setKind(string $kind): void
    {
        $this->kind = $kind;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('kind', 'account', 'category', 'party', 'recurring', 'attachments', 'q');
        $this->resetPage();
    }

    #[On('transaction-saved')]
    public function refresh(): void
    {
        unset($this->transactions, $this->summary, $this->counts, $this->dayNets);
    }

    #[Computed]
    public function filters(): TransactionFilters
    {
        return TransactionFilters::fromArray([
            'month' => $this->month,
            'kind' => $this->kind,
            'account' => $this->account,
            'category' => $this->category,
            'party' => $this->party,
            'recurring' => $this->recurring,
            'attachments' => $this->attachments,
            'q' => $this->q,
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Transaction>
     */
    #[Computed]
    public function transactions(): LengthAwarePaginator
    {
        return $this->filters->query()
            ->with(['moneyAccount', 'toMoneyAccount', 'category.parent', 'party', 'recurringRule'])
            ->orderByDesc('occurred_on')
            ->orderByDesc('id')
            ->paginate(25);
    }

    /**
     * @return array{income: Money, expenses: Money, net: Money, transfers: Money}
     */
    #[Computed]
    public function summary(): array
    {
        return $this->filters->summary($this->workspace);
    }

    /**
     * @return array{all: int, income: int, expense: int, transfer: int}
     */
    #[Computed]
    public function counts(): array
    {
        return $this->filters->counts($this->workspace);
    }

    /**
     * @return array<string, Money>
     */
    #[Computed]
    public function dayNets(): array
    {
        $dates = $this->transactions->getCollection()->map(fn (Transaction $transaction): string => $transaction->occurred_on->toDateString())->unique()->values()->all();

        return $this->filters->dayNets($this->workspace, $dates);
    }

    /**
     * @return Collection<int, MoneyAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return MoneyAccount::query()->ordered()->get();
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        return Category::query()->with('parent')->orderBy('kind')->orderBy('sort_order')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Party>
     */
    #[Computed]
    public function parties(): Collection
    {
        return Party::query()->active()->orderBy('name')->limit(200)->get();
    }

    /**
     * The last 24 months for the period selector, newest first.
     *
     * @return list<CarbonImmutable>
     */
    #[Computed]
    public function months(): array
    {
        $start = Clock::today()->startOfMonth();

        return array_map(fn (int $offset): CarbonImmutable => $start->subMonths($offset), range(0, 23));
    }

    public function hasFilters(): bool
    {
        return $this->kind !== '' || $this->account !== '' || $this->category !== '' || $this->party !== '' || $this->recurring || $this->attachments || $this->q !== '';
    }

    public function render(): View
    {
        return view('livewire.transactions.index')->title(__('transactions.title'));
    }
}
