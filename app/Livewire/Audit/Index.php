<?php

namespace App\Livewire\Audit;

use App\Models\AuditRecord;
use App\Models\ExchangeRate;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Membership;
use App\Models\Party;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The workspace change history: who did what, when, before and after (FR-036, FR-037).
 */
class Index extends Component
{
    use WithPagination;

    /** Filter keys mapped to the audited models. */
    public const TYPES = [
        'workspace' => Workspace::class,
        'membership' => Membership::class,
        'party' => Party::class,
        'exchange_rate' => ExchangeRate::class,
        'ledger_account' => LedgerAccount::class,
        'financial_period' => FinancialPeriod::class,
        'journal_entry' => JournalEntry::class,
    ];

    public Workspace $workspace;

    #[Url]
    public string $event = '';

    #[Url]
    public string $type = '';

    #[Url]
    public ?int $userId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('audit.view'), 403);
    }

    public function updating(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, AuditRecord>
     */
    #[Computed]
    public function records(): LengthAwarePaginator
    {
        return AuditRecord::query()
            ->with('user')
            ->where('workspace_id', $this->workspace->id)
            ->when($this->event !== '', fn ($query) => $query->where('event', $this->event))
            ->when(isset(self::TYPES[$this->type]), fn ($query) => $query->where('auditable_type', (new (self::TYPES[$this->type]))->getMorphClass()))
            ->when($this->userId, fn ($query) => $query->where('user_id', $this->userId))
            ->latest('id')
            ->paginate(30);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        return User::query()
            ->whereIn('id', AuditRecord::query()->where('workspace_id', $this->workspace->id)->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function typeLabel(string $auditableType): string
    {
        $key = array_search($auditableType, array_map(fn (string $class): string => (new $class)->getMorphClass(), self::TYPES), true);

        return $key !== false ? __('audit.type.'.$key) : class_basename($auditableType);
    }

    public function render(): View
    {
        return view('livewire.audit.index', [
            'events' => ['created', 'updated', 'deleted', 'permission_changed'],
        ])->title(__('nav.audit'));
    }
}
