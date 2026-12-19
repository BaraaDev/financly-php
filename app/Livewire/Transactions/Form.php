<?php

namespace App\Livewire\Transactions;

use App\Actions\Recurring\ApproveOccurrence;
use App\Actions\Recurring\CreateRecurringRule;
use App\Actions\Transactions\AddAttachment;
use App\Actions\Transactions\CorrectTransaction;
use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\CategoryKind;
use App\Enums\RateSource;
use App\Enums\RecurrenceEnd;
use App\Enums\RecurrenceFrequency;
use App\Enums\RecurrenceMode;
use App\Enums\TransactionKind;
use App\Exceptions\StaleTransaction;
use App\Ledger\Exceptions\LedgerException;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Livewire\Forms\TransactionForm;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\RecurringOccurrence;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Finance\AccountBalances;
use App\Support\Money\MoneyFormatter;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Record or correct income, an expense or a transfer in a dialog (artboards 06 and 38).
 * Opened from anywhere in the workspace with the "open-transaction-form" event.
 */
class Form extends Component
{
    use WithFileUploads;

    public Workspace $workspace;

    public TransactionForm $form;

    /** @var array{from: string, to: string, date: string}|null */
    public ?array $missingRate = null;

    public string $rateValue = '';

    public ?string $ledgerError = null;

    /** @var array{by: string, mine: array<string, string>, latest: array<string, string>}|null */
    public ?array $conflict = null;

    public bool $comparing = false;

    /** Whether the dialog was opened in this page; until then nothing of the form is drawn. */
    public bool $opened = false;

    #[On('open-transaction-form')]
    public function open(string $kind = 'expense', ?string $transaction = null, ?string $account = null, ?int $occurrence = null): void
    {
        $this->resetErrorBag();
        $this->reset('missingRate', 'rateValue', 'ledgerError', 'conflict', 'comparing');

        if ($occurrence !== null) {
            $this->authorize('create', Transaction::class);
            $waiting = RecurringOccurrence::query()->with('rule')->findOrFail($occurrence);
            $this->form->fillFromOccurrence($waiting->id, $waiting->rule->template, $waiting->due_on->toDateString());
        } elseif ($transaction !== null) {
            $model = Transaction::query()->where('ulid', $transaction)->firstOrFail();
            $this->authorize('update', $model);
            $this->form->fillFrom($model);
        } else {
            $this->authorize('create', Transaction::class);
            $this->form->start(
                TransactionKind::tryFrom($kind)?->value ?? 'expense',
                $account ?? $this->accounts->first()?->ulid,
            );
        }

        $this->opened = true;
        $this->dispatch('open-dialog', 'transaction-form');
    }

    public function updatedFormKind(): void
    {
        $this->form->category = null;
        $this->form->to_money_account = null;
        $this->form->to_amount = null;
    }

    public function pickCategory(string $ulid): void
    {
        $this->form->category = $ulid;
    }

    public function save(RecordTransaction $recordTransaction, CorrectTransaction $correctTransaction, AddAttachment $addAttachment): void
    {
        $createRecurringRule = app(CreateRecurringRule::class);
        $approveOccurrence = app(ApproveOccurrence::class);

        $existing = $this->form->editing ? Transaction::query()->where('ulid', $this->form->editing)->firstOrFail() : null;
        $this->authorize($existing ? 'update' : 'create', $existing ?? Transaction::class);

        $this->form->validate();
        $this->reset('ledgerError', 'missingRate');

        $data = TransactionData::fromInput($this->form->payload());

        try {
            $transaction = match (true) {
                $existing !== null => $correctTransaction->handle($existing, $data, $this->form->version, Auth::user()),
                $this->form->occurrence !== null => $approveOccurrence->handle(RecurringOccurrence::query()->findOrFail($this->form->occurrence), $data, Auth::user()),
                $this->form->repeats() => $createRecurringRule->handle($this->workspace, $data, $this->form->repeatPayload(), Auth::user(), $this->form->client_request_id),
                default => $recordTransaction->handle($this->workspace, $data, Auth::user(), $this->form->client_request_id),
            };
        } catch (MissingExchangeRate $exception) {
            $this->missingRate = ['from' => $exception->from, 'to' => $exception->to, 'date' => $exception->date];

            return;
        } catch (LedgerException $exception) {
            $this->ledgerError = $exception->getMessage();

            return;
        } catch (StaleTransaction $exception) {
            $this->conflict = [
                'by' => $exception->latest->updated_by ? (string) User::query()->find($exception->latest->updated_by)?->name : '',
                'mine' => $this->summaryOf($data->amount, $data->category?->name(), $data->occurredOn->toDateString(), $data->description),
                'latest' => $this->summaryOf($exception->latest->amount, $exception->latest->category?->name(), $exception->latest->occurred_on->toDateString(), $exception->latest->description),
            ];

            return;
        }

        foreach ($this->form->attachments as $upload) {
            $addAttachment->handle($transaction, $upload, Auth::user());
        }

        $kind = $transaction->kind->value;
        $message = $existing !== null
            ? __('transactions.corrected')
            : __('transactions.saved.'.$kind, ['amount' => MoneyFormatter::number($transaction->amount).' '.MoneyFormatter::currencyLabel($transaction->currency)]);

        $this->form->reset();
        $this->dispatch('close-dialog');
        $this->dispatch('transaction-saved', transaction: $transaction->ulid);
        $this->dispatch('toast', message: $message);
    }

    /**
     * Save the missing day's rate from inside the form, then finish saving the transaction (FR-011).
     */
    public function saveRate(RecordTransaction $recordTransaction, CorrectTransaction $correctTransaction, AddAttachment $addAttachment): void
    {
        $this->authorize('create', ExchangeRate::class);

        $this->validate(['rateValue' => ['required', 'regex:/^\d{1,10}(\.\d{1,10})?$/', 'not_regex:/^0+(\.0+)?$/']]);

        ExchangeRate::query()->updateOrCreate(
            ['workspace_id' => $this->workspace->id, 'from_currency' => $this->missingRate['from'], 'to_currency' => $this->missingRate['to'], 'effective_on' => $this->missingRate['date']],
            ['rate' => $this->rateValue, 'source' => RateSource::Manual, 'created_by' => Auth::id()],
        );

        $this->reset('missingRate', 'rateValue');
        $this->save($recordTransaction, $correctTransaction, $addAttachment);
    }

    /**
     * Load the version someone else saved, so the user edits on top of it.
     */
    public function showLatest(): void
    {
        $this->form->fillFrom(Transaction::query()->where('ulid', $this->form->editing)->firstOrFail());
        $this->reset('conflict', 'comparing');
    }

    public function removeUpload(int $index): void
    {
        unset($this->form->attachments[$index]);
        $this->form->attachments = array_values($this->form->attachments);
    }

    /**
     * @return Collection<int, MoneyAccount>
     */
    #[Computed]
    public function accounts(): Collection
    {
        return MoneyAccount::query()->active()->ordered()->get();
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        $kind = TransactionKind::tryFrom($this->form->kind)?->categoryKind() ?? CategoryKind::Expense;
        $categories = Category::query()->active()->ofKind($kind)->orderBy('sort_order')->orderBy('id')->get();

        return $categories->whereNull('parent_id')
            ->flatMap(fn (Category $main): Collection => collect([$main])->merge($categories->where('parent_id', $main->id)))
            ->values();
    }

    /**
     * @return Collection<int, Party>
     */
    #[Computed]
    public function parties(): Collection
    {
        return Party::query()->active()->orderBy('name')->limit(200)->get();
    }

    #[Computed]
    public function sourceAccount(): ?MoneyAccount
    {
        return $this->accounts->firstWhere('ulid', $this->form->money_account);
    }

    #[Computed]
    public function destinationAccount(): ?MoneyAccount
    {
        return $this->accounts->firstWhere('ulid', $this->form->to_money_account);
    }

    #[Computed]
    public function sourceBalance(): ?Money
    {
        return $this->sourceAccount ? AccountBalances::for($this->workspace)->balanceOf($this->sourceAccount)->balance : null;
    }

    /**
     * Money out of an account beyond its balance is allowed, with a warning; cards are naturally negative (spec edge case).
     */
    #[Computed]
    public function overBalance(): bool
    {
        $amount = $this->typedAmount();

        if ($amount === null || $this->form->editing !== null || $this->form->kind === 'income' || $this->sourceAccount?->kind->isLiability() !== false) {
            return false;
        }

        return $amount->isGreaterThan($this->sourceBalance);
    }

    #[Computed]
    public function impliedRate(): ?string
    {
        $source = $this->sourceAccount;
        $destination = $this->destinationAccount;

        if ($this->form->kind !== 'transfer' || $source === null || $destination === null || $source->currency === $destination->currency) {
            return null;
        }

        try {
            $sent = Money::of(str_replace(',', '', $this->form->amount), $source->currency);
            $received = Money::of(str_replace(',', '', (string) $this->form->to_amount), $destination->currency);
        } catch (MathException|InvalidArgumentException) {
            return null;
        }

        return $sent->isZero() ? null : (string) $received->getAmount()->dividedBy($sent->getAmount(), 4, RoundingMode::HalfEven);
    }

    private function typedAmount(): ?Money
    {
        if ($this->sourceAccount === null || trim($this->form->amount) === '') {
            return null;
        }

        try {
            return Money::of(str_replace(',', '', $this->form->amount), $this->sourceAccount->currency);
        } catch (MathException|InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return array<string, string>
     */
    private function summaryOf(Money $amount, ?string $category, string $date, ?string $description): array
    {
        return [
            __('transactions.amount') => MoneyFormatter::number($amount),
            __('transactions.category') => (string) $category,
            __('transactions.date') => $date,
            __('transactions.description') => (string) $description,
        ];
    }

    public function render(): View
    {
        return view('livewire.transactions.form', [
            'kinds' => TransactionKind::cases(),
            'frequencies' => RecurrenceFrequency::cases(),
            'endModes' => RecurrenceEnd::cases(),
            'modes' => RecurrenceMode::cases(),
        ]);
    }
}
