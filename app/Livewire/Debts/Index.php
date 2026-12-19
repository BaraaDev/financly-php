<?php

namespace App\Livewire\Debts;

use App\Enums\DebtDirection;
use App\Models\Debt;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\DebtSummary;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every debt in both directions with the outstanding totals, filters and the next installment (artboard 27, US3).
 */
class Index extends Component
{
    use WithPagination;

    public const STATUSES = ['owed_to_me', 'i_owe', 'overdue', 'paid', 'written_off'];

    public const SORTS = ['next_due', 'remaining', 'newest'];

    public Workspace $workspace;

    #[Url]
    public string $status = '';

    #[Url]
    public string $party = '';

    #[Url]
    public string $currency = '';

    #[Url]
    public string $sort = 'next_due';

    public string $statementParty = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Debt::class);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['status', 'party', 'currency', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function setStatus(string $status): void
    {
        $this->status = in_array($status, self::STATUSES, true) ? $status : '';
        $this->resetPage();
    }

    public function openStatement(): void
    {
        if ($this->statementParty !== '') {
            $this->redirectRoute('parties.statement', ['workspace' => $this->workspace, 'party' => $this->statementParty], navigate: true);
        }
    }

    #[On('debt-saved')]
    public function refresh(): void
    {
        unset($this->debts, $this->summary, $this->counts);
    }

    /**
     * Debts matching the party and currency filters, before the status chip.
     *
     * @return Builder<Debt>
     */
    private function scoped(): Builder
    {
        return Debt::query()
            ->when($this->party !== '', fn (Builder $query) => $query->whereRelation('party', 'ulid', $this->party))
            ->when($this->currency !== '', fn (Builder $query) => $query->where('debts.currency', $this->currency));
    }

    /**
     * @return LengthAwarePaginator<int, Debt>
     */
    #[Computed]
    public function debts(): LengthAwarePaginator
    {
        $today = Clock::today();
        $query = DebtSummary::withFigures($this->scoped()->select('debts.*'))
            ->with(['party', 'installments', 'allInstallments', 'payments', 'followUps']);

        match ($this->status) {
            'owed_to_me' => $query->where('direction', DebtDirection::OwedToMe),
            'i_owe' => $query->where('direction', DebtDirection::IOwe),
            'overdue' => DebtSummary::whereOverdue($query, $today),
            'paid' => DebtSummary::wherePaid($query),
            'written_off' => $query->where('closed_reason', 'written_off'),
            default => null,
        };

        match ($this->sort) {
            'remaining' => $query->orderByDesc('remaining_minor'),
            'newest' => $query->orderByDesc('debts.started_on'),
            default => $query->orderByRaw('case when debts.closed_reason is null then 0 else 1 end')->orderByRaw('next_due_on asc nulls last'),
        };

        return $query->orderByDesc('debts.id')->paginate(25);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function summary(): array
    {
        return DebtSummary::for($this->workspace, $this->party ?: null, $this->currency ?: null);
    }

    /**
     * @return array{all: int, owed_to_me: int, i_owe: int, overdue: int, paid: int, written_off: int}
     */
    #[Computed]
    public function counts(): array
    {
        return DebtSummary::counts($this->scoped());
    }

    /**
     * @return Collection<int, Party>
     */
    #[Computed]
    public function parties(): Collection
    {
        return Party::query()->whereIn('id', Debt::query()->select('party_id'))->orderBy('name')->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function currencies(): array
    {
        return Debt::query()->distinct()->orderBy('currency')->pluck('currency')->all();
    }

    public function render(): View
    {
        return view('livewire.debts.index')->title(__('debts.title'));
    }
}
