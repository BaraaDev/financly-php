<?php

namespace App\Livewire\Ledger;

use App\Enums\Side;
use App\Ledger\Exceptions\LedgerException;
use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Ledger\PostingRequest;
use App\Models\Currency;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Rules\ValidMoney;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Journal entries: list, manual entry and reversal (artboard 23, FR-034).
 */
class Entries extends Component
{
    use WithPagination;

    public Workspace $workspace;

    public string $posted_on = '';

    public string $description = '';

    /** @var list<array{account_id: ?int, side: string, amount: string, currency: string, party_id: ?int}> */
    public array $lines = [];

    public function mount(): void
    {
        $this->authorize('viewAny', JournalEntry::class);
        $this->resetForm();
    }

    public function addLine(): void
    {
        $this->lines[] = $this->blankLine(Side::Credit);
    }

    public function removeLine(int $index): void
    {
        if (count($this->lines) > 2) {
            unset($this->lines[$index]);
            $this->lines = array_values($this->lines);
        }
    }

    public function post(LedgerPoster $poster): void
    {
        $this->authorize('create', JournalEntry::class);

        $this->validate([
            'posted_on' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.side' => ['required', Rule::enum(Side::class)],
            'lines.*.currency' => ['required', 'size:3', Rule::exists('currencies', 'code')],
            'lines.*.party_id' => ['nullable', 'integer'],
        ]);

        foreach ($this->lines as $index => $line) {
            $this->validate(["lines.{$index}.amount" => ['required', new ValidMoney($line['currency'])]]);
        }

        try {
            $entry = $poster->post(new PostingRequest(
                workspace: $this->workspace,
                postedOn: CarbonImmutable::parse($this->posted_on),
                description: $this->description,
                lines: array_map($this->toPostingLine(...), $this->lines),
                actor: Auth::user(),
            ));
        } catch (LedgerException|InvalidArgumentException $exception) {
            $this->addError('entry', $exception->getMessage());

            return;
        }

        $this->resetForm();
        $this->resetPage();
        $this->dispatch('close-dialog');
        $this->dispatch('toast', message: __('ledger_ui.posted', ['number' => $entry->displayNumber()]));
    }

    public function reverse(int $entryId, LedgerPoster $poster): void
    {
        $entry = JournalEntry::query()->findOrFail($entryId);
        $this->authorize('reverse', $entry);

        try {
            $reversal = $poster->reverse($entry, CarbonImmutable::today(), Auth::user());
        } catch (LedgerException $exception) {
            $this->addError('entry', $exception->getMessage());

            return;
        }

        $this->dispatch('toast', message: __('ledger_ui.reversed', ['number' => $reversal->displayNumber()]));
    }

    /**
     * @return LengthAwarePaginator<int, JournalEntry>
     */
    #[Computed]
    public function entries(): LengthAwarePaginator
    {
        return JournalEntry::query()
            ->with(['lines.account', 'creator', 'reversal'])
            ->latest('number')
            ->paginate(20);
    }

    /**
     * @return Collection<int, LedgerAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return LedgerAccount::query()->postable()->orderBy('code')->get();
    }

    /**
     * @return Collection<int, Party>
     */
    #[Computed]
    public function parties(): Collection
    {
        return Party::query()->active()->orderBy('name')->get(['id', 'name']);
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
        return view('livewire.ledger.entries')->title(__('nav.ledger_entries'));
    }

    /**
     * @param  array{account_id: ?int, side: string, amount: string, currency: string, party_id: ?int}  $line
     */
    private function toPostingLine(array $line): PostingLine
    {
        return new PostingLine(
            account: LedgerAccount::query()->findOrFail($line['account_id']),
            side: Side::from($line['side']),
            amount: Money::of(str_replace(',', '', $line['amount']), $line['currency']),
            party: $line['party_id'] ? Party::query()->findOrFail($line['party_id']) : null,
        );
    }

    private function resetForm(): void
    {
        $this->posted_on = now()->toDateString();
        $this->description = '';
        $this->lines = [$this->blankLine(Side::Debit), $this->blankLine(Side::Credit)];
        $this->resetErrorBag();
    }

    /**
     * @return array{account_id: ?int, side: string, amount: string, currency: string, party_id: ?int}
     */
    private function blankLine(Side $side): array
    {
        return ['account_id' => null, 'side' => $side->value, 'amount' => '', 'currency' => $this->workspace->base_currency, 'party_id' => null];
    }
}
