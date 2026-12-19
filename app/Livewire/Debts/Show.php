<?php

namespace App\Livewire\Debts;

use App\Actions\Debts\AddDebtDocument;
use App\Actions\Debts\DebtData;
use App\Actions\Debts\DeleteDebt;
use App\Actions\Debts\DeleteDebtPayment;
use App\Actions\Debts\ForgiveDebt;
use App\Actions\Debts\PrepareReminder;
use App\Actions\Debts\SettleDebt;
use App\Actions\Debts\WriteOffDebt;
use App\Actions\Transactions\RemoveAttachment;
use App\Http\Requests\Transactions\StoreAttachmentRequest;
use App\Ledger\Exceptions\LedgerException;
use App\Models\Attachment;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Rules\ValidMoney;
use App\Support\Finance\Clock;
use App\Support\Finance\PartyStatement;
use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One debt in full: tiles, the installment schedule, its statement and documents, details and the follow-up log (artboard 17).
 */
class Show extends Component
{
    use WithFileUploads;

    public Workspace $workspace;

    public Debt $debt;

    #[Url]
    public string $tab = 'schedule';

    public string $closeAmount = '';

    public string $closeDate = '';

    public string $closeNote = '';

    public string $closeAccount = '';

    public string $closeAccountAmount = '';

    public string $reminderText = '';

    public string $reminderUrl = '';

    public mixed $upload = null;

    public function mount(): void
    {
        $this->authorize('view', $this->debt);
        $this->tab = in_array($this->tab, ['schedule', 'statement', 'documents'], true) ? $this->tab : 'schedule';
    }

    public function recordPayment(): void
    {
        $this->dispatch('open-debt-payment', debt: $this->debt->ulid);
    }

    public function sendReminder(PrepareReminder $prepareReminder): void
    {
        $this->authorize('pay', $this->debt);

        ['text' => $this->reminderText, 'share_url' => $this->reminderUrl] = $prepareReminder->handle($this->debt, Auth::user());
        $this->dispatch('open-dialog', 'debt-reminder');
    }

    public function confirm(string $action): void
    {
        $this->authorize(match ($action) {
            'write-off' => 'writeOff',
            'delete' => 'delete',
            default => 'pay',
        }, $this->debt);

        $this->resetErrorBag();
        $this->closeDate = Clock::today()->toDateString();
        $this->closeNote = '';
        $this->closeAccount = (string) $this->accounts->first()?->ulid;
        $this->closeAccountAmount = '';
        $this->closeAmount = match ($action) {
            'forgive' => MoneyFormatter::number($this->debt->remainingPrincipal()),
            default => '',
        };

        $this->dispatch('open-dialog', 'debt-'.$action);
    }

    public function forgive(ForgiveDebt $forgiveDebt): void
    {
        $this->authorize('pay', $this->debt);
        $this->validate([
            'closeAmount' => ['required', new ValidMoney($this->debt->currency)],
            'closeDate' => ['required', 'date'],
            'closeNote' => ['nullable', 'string', 'max:255'],
        ]);

        $amount = Money::of(DebtData::plain($this->closeAmount), $this->debt->currency);

        $this->runClosing(fn () => $forgiveDebt->handle($this->debt, $amount, CarbonImmutable::parse($this->closeDate), $this->closeNote ?: null, Auth::user()),
            __('debts.close.forgiven', ['amount' => MoneyFormatter::number($amount)]));
    }

    public function settle(SettleDebt $settleDebt): void
    {
        $this->authorize('pay', $this->debt);
        $account = $this->accounts->firstWhere('ulid', $this->closeAccount);
        $this->validate([
            'closeAmount' => ['required', 'numeric', 'min:0'],
            'closeDate' => ['required', 'date'],
            'closeAccount' => [Rule::requiredIf(fn (): bool => (float) DebtData::plain($this->closeAmount ?: '0') > 0), Rule::in($this->accounts->pluck('ulid')->all())],
            'closeAccountAmount' => $account !== null && $account->currency !== $this->debt->currency && (float) DebtData::plain($this->closeAmount ?: '0') > 0
                ? ['required', new ValidMoney($account->currency)]
                : ['nullable'],
            'closeNote' => ['nullable', 'string', 'max:255'],
        ]);

        $amount = Money::of(DebtData::plain($this->closeAmount), $this->debt->currency);
        $accountAmount = $account !== null && $this->closeAccountAmount !== '' ? Money::of(DebtData::plain($this->closeAccountAmount), $account->currency) : null;

        $this->runClosing(fn () => $settleDebt->handle($this->debt, $amount, CarbonImmutable::parse($this->closeDate), $account ?? $this->accounts->first(), $accountAmount, $this->closeNote ?: null, Auth::user()),
            __('debts.close.settled'));
    }

    public function writeOff(WriteOffDebt $writeOffDebt): void
    {
        $this->authorize('writeOff', $this->debt);
        $this->validate(['closeDate' => ['required', 'date'], 'closeNote' => ['nullable', 'string', 'max:255']]);

        $this->runClosing(fn () => $writeOffDebt->handle($this->debt, CarbonImmutable::parse($this->closeDate), $this->closeNote ?: null, Auth::user()),
            __('debts.close.written_off'));
    }

    public function delete(DeleteDebt $deleteDebt): void
    {
        $this->authorize('delete', $this->debt);

        try {
            $deleteDebt->handle($this->debt, Auth::user());
        } catch (LedgerException $exception) {
            $this->dispatch('close-dialog');
            $this->addError('debt', $exception->getMessage());

            return;
        }

        session()->flash('status', __('debts.form.deleted'));
        $this->redirectRoute('debts.index', $this->workspace, navigate: true);
    }

    public function deletePayment(string $ulid, DeleteDebtPayment $deleteDebtPayment): void
    {
        $this->authorize('pay', $this->debt);
        $payment = DebtPayment::query()->where('debt_id', $this->debt->id)->where('ulid', $ulid)->firstOrFail();

        $this->runClosing(fn () => $deleteDebtPayment->handle($payment, Auth::user()), __('debts.payment.deleted'));
    }

    public function updatedUpload(AddDebtDocument $addDebtDocument): void
    {
        $this->authorize('update', $this->debt);
        $this->validate(['upload' => StoreAttachmentRequest::FILE_RULES]);

        $addDebtDocument->handle($this->debt, $this->upload, Auth::user());
        $this->reset('upload');
        $this->debt->unsetRelation('attachments');
    }

    public function removeDocument(string $ulid, RemoveAttachment $removeAttachment): void
    {
        $this->authorize('update', $this->debt);
        $attachment = Attachment::query()->where('attachable_type', $this->debt->getMorphClass())->where('attachable_id', $this->debt->id)->where('ulid', $ulid)->firstOrFail();

        $removeAttachment->handle($attachment);
        $this->debt->unsetRelation('attachments');
    }

    #[On('debt-saved')]
    public function refreshDebt(): void
    {
        $this->debt->refresh();
        unset($this->statement);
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
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function statement(): array
    {
        return PartyStatement::for($this->workspace, $this->debt->party, debt: $this->debt);
    }

    /**
     * @param  callable(): mixed  $action
     */
    private function runClosing(callable $action, string $message): void
    {
        try {
            $action();
        } catch (LedgerException $exception) {
            $this->addError('debt', $exception->getMessage());
            $this->dispatch('close-dialog');

            return;
        }

        $this->dispatch('close-dialog');
        $this->dispatch('toast', message: $message);
        $this->refreshDebt();
    }

    public function render(): View
    {
        $this->debt->load([
            'party', 'moneyAccount', 'creator', 'attachments', 'installments', 'allInstallments',
            'payments' => fn ($query) => $query->with(['moneyAccount', 'allocations']),
            'followUps' => fn ($query) => $query->with('creator'),
        ]);

        return view('livewire.debts.show')->title($this->debt->party->name.' · '.$this->debt->title);
    }
}
