<?php

namespace App\Livewire\Debts;

use App\Actions\Debts\CreateDebt;
use App\Actions\Debts\DebtData;
use App\Actions\Parties\CreateParty;
use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\InterestModel;
use App\Enums\PartyKind;
use App\Enums\PartyRole;
use App\Enums\RatePeriod;
use App\Http\Requests\Debts\StoreDebtRequest;
use App\Http\Requests\Transactions\StoreAttachmentRequest;
use App\Ledger\Exceptions\LedgerException;
use App\Models\Currency;
use App\Models\Debt;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use App\Support\Finance\DebtSchedule;
use App\Support\Money\MoneyFormatter;
use Brick\Math\Exception\MathException;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Record a debt with its schedule in a dialog, with an editable preview of the installments (US1, US4).
 * Opened from anywhere in the workspace with the "open-debt-form" event.
 */
class Form extends Component
{
    use WithFileUploads;

    public Workspace $workspace;

    public string $direction = 'owed_to_me';

    public string $party = '';

    public string $new_party_name = '';

    public string $title = '';

    public string $amount = '';

    public string $currency = '';

    public string $started_on = '';

    public string $due_on = '';

    public string $origin = 'account_movement';

    public string $money_account = '';

    public string $account_amount = '';

    public int $installments_count = 1;

    public string $frequency = 'monthly';

    public string $first_due_on = '';

    public string $interest_model = 'none';

    public string $interest_rate = '';

    public string $rate_period = 'yearly';

    public string $interest_method = 'reducing_balance';

    public string $interest_amount = '';

    public string $reason = '';

    public string $repayment_method = '';

    public string $notes = '';

    /** @var list<array{due_on: string, principal: string, interest: string}> */
    public array $schedule = [];

    public bool $scheduleEdited = false;

    /** @var list<mixed> */
    public array $documents = [];

    public string $client_request_id = '';

    public ?string $ledgerError = null;

    /** Whether the dialog was opened in this page; until then nothing of the form is drawn. */
    public bool $opened = false;

    #[On('open-debt-form')]
    public function open(?string $direction = null, ?string $party = null): void
    {
        $this->authorize('create', Debt::class);
        $this->resetErrorBag();
        $this->resetExcept('workspace');

        $today = Clock::today();
        $this->direction = DebtDirection::tryFrom((string) $direction)?->value ?? DebtDirection::OwedToMe->value;
        $this->party = (string) $party;
        $this->currency = $this->workspace->base_currency;
        $this->started_on = $today->toDateString();
        $this->first_due_on = $today->addMonthNoOverflow()->toDateString();
        $this->money_account = (string) $this->accounts->first()?->ulid;
        $this->origin = $this->accounts->isEmpty() ? DebtOrigin::ExistingBalance->value : DebtOrigin::AccountMovement->value;
        $this->client_request_id = (string) Str::uuid();

        $this->opened = true;
        $this->dispatch('open-dialog', 'debt-form');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['amount', 'currency', 'installments_count', 'frequency', 'first_due_on', 'started_on', 'interest_model', 'interest_rate', 'rate_period', 'interest_method', 'interest_amount'], true)) {
            $this->scheduleEdited = false;
        }

        if ($property === 'money_account' && $this->account !== null) {
            $this->currency = $this->account->currency;
        }

        if (str_starts_with($property, 'schedule.')) {
            $this->scheduleEdited = true;
        }
    }

    public function save(CreateDebt $createDebt, CreateParty $createParty): void
    {
        $this->authorize('create', Debt::class);

        if ($this->party === '' && trim($this->new_party_name) !== '') {
            $this->authorize('create', Party::class);
            $this->validate(['new_party_name' => ['required', 'string', 'max:120']]);
            $this->party = $createParty->handle($this->workspace, [
                'kind' => PartyKind::Person,
                'name' => trim($this->new_party_name),
                'roles' => [$this->direction === DebtDirection::OwedToMe->value ? PartyRole::Contact : PartyRole::Lender],
            ])->ulid;
            $this->new_party_name = '';
            unset($this->parties);
        }

        $input = $this->input();
        $this->validate([
            ...StoreDebtRequest::rulesFor($input),
            'documents' => ['array', 'max:5'],
            'documents.*' => StoreAttachmentRequest::FILE_RULES,
        ]);
        $this->ledgerError = null;

        try {
            $debt = $createDebt->handle($this->workspace, DebtData::fromInput($input), Auth::user(), $this->client_request_id, $this->documents);
        } catch (LedgerException $exception) {
            $this->ledgerError = $exception->getMessage();

            return;
        }

        session()->flash('status', __('debts.form.saved', ['amount' => MoneyFormatter::number($debt->principal).' '.MoneyFormatter::currencyLabel($debt->currency)]));
        $this->redirectRoute('debts.show', ['workspace' => $this->workspace, 'debt' => $debt]);
    }

    public function removeDocument(int $index): void
    {
        unset($this->documents[$index]);
        $this->documents = array_values($this->documents);
    }

    /**
     * The installments shown in the preview: the user's edits, or freshly generated ones.
     *
     * @return list<array{due_on: string, principal: string, interest: string}>
     */
    #[Computed]
    public function preview(): array
    {
        if ($this->scheduleEdited && $this->schedule !== []) {
            return $this->schedule;
        }

        try {
            $count = max(1, min(360, $this->installments_count));
            $rows = DebtSchedule::generate(
                Money::of(DebtData::plain($this->amount), $this->currency),
                $count,
                $count > 1 ? InstallmentFrequency::from($this->frequency) : null,
                CarbonImmutable::parse($this->first_due_on ?: $this->started_on),
                DebtData::interestFromInput($this->input(), $this->currency),
            );
        } catch (MathException|InvalidArgumentException|\ValueError|\TypeError|InvalidFormatException) {
            return $this->schedule = [];
        }

        return $this->schedule = array_map(fn (array $row): array => [
            'due_on' => $row['due_on']->toDateString(),
            'principal' => (string) Money::ofMinor($row['principal_minor'], $this->currency)->getAmount(),
            'interest' => (string) Money::ofMinor($row['interest_minor'], $this->currency)->getAmount(),
        ], $rows);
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
        return $this->origin === DebtOrigin::AccountMovement->value ? $this->accounts->firstWhere('ulid', $this->money_account) : null;
    }

    /**
     * @return Collection<int, Party>
     */
    #[Computed]
    public function parties(): Collection
    {
        return Party::query()->active()->orderBy('name')->limit(300)->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function currencies(): array
    {
        return Currency::query()->orderBy('code')->pluck('code')->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function input(): array
    {
        return [
            'direction' => $this->direction,
            'party' => $this->party ?: null,
            'title' => $this->title,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'started_on' => $this->started_on,
            'due_on' => $this->due_on ?: null,
            'origin' => $this->origin,
            'money_account' => $this->money_account ?: null,
            'account_amount' => $this->account_amount ?: null,
            'installments_count' => $this->installments_count,
            'frequency' => $this->installments_count > 1 ? $this->frequency : null,
            'first_due_on' => $this->first_due_on ?: null,
            'interest_model' => $this->interest_model,
            'interest_rate' => $this->interest_rate ?: null,
            'rate_period' => $this->rate_period,
            'interest_method' => $this->interest_method,
            'interest_amount' => $this->interest_amount ?: null,
            'reason' => $this->reason ?: null,
            'repayment_method' => $this->repayment_method ?: null,
            'notes' => $this->notes ?: null,
            'schedule' => $this->scheduleEdited ? $this->schedule : null,
        ];
    }

    public function render(): View
    {
        return view('livewire.debts.form', [
            'directions' => DebtDirection::cases(),
            'origins' => DebtOrigin::cases(),
            'frequencies' => InstallmentFrequency::cases(),
            'models' => InterestModel::cases(),
            'periods' => RatePeriod::cases(),
            'methods' => InterestMethod::cases(),
        ]);
    }
}
