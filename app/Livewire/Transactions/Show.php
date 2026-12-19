<?php

namespace App\Livewire\Transactions;

use App\Actions\Transactions\AddAttachment;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\RemoveAttachment;
use App\Exceptions\StaleTransaction;
use App\Http\Requests\Transactions\StoreAttachmentRequest;
use App\Ledger\Exceptions\LedgerException;
use App\Models\Attachment;
use App\Models\Transaction;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * One transaction in full: amounts, receipts and its ledger history (US2).
 */
class Show extends Component
{
    use WithFileUploads;

    public Workspace $workspace;

    public Transaction $transaction;

    public mixed $upload = null;

    public function mount(): void
    {
        $this->authorize('view', $this->transaction);
    }

    public function edit(): void
    {
        $this->dispatch('open-transaction-form', transaction: $this->transaction->ulid);
    }

    public function confirmDelete(): void
    {
        $this->authorize('delete', $this->transaction);
        $this->dispatch('open-dialog', 'delete-transaction');
    }

    public function delete(DeleteTransaction $deleteTransaction): void
    {
        $this->authorize('delete', $this->transaction);

        try {
            $deleteTransaction->handle($this->transaction, $this->transaction->version, Auth::user());
        } catch (LedgerException|StaleTransaction $exception) {
            $this->dispatch('close-dialog');
            $this->addError('transaction', $exception->getMessage());

            return;
        }

        session()->flash('status', __('transactions.deleted'));

        $this->redirect(
            Route::has('transactions.index') ? route('transactions.index', $this->workspace) : route('dashboard', $this->workspace),
            navigate: true,
        );
    }

    public function updatedUpload(AddAttachment $addAttachment): void
    {
        $this->authorize('update', $this->transaction);
        $this->validate(['upload' => StoreAttachmentRequest::FILE_RULES]);

        $addAttachment->handle($this->transaction, $this->upload, Auth::user());
        $this->reset('upload');
        $this->transaction->refresh();
    }

    public function removeAttachment(string $ulid, RemoveAttachment $removeAttachment): void
    {
        $attachment = Attachment::query()->where('ulid', $ulid)->firstOrFail();
        $this->authorize('delete', $attachment);

        $removeAttachment->handle($attachment);
        $this->transaction->refresh();
    }

    #[On('transaction-saved')]
    public function refreshTransaction(): void
    {
        $this->transaction->refresh();
    }

    public function render(): View
    {
        $this->transaction->load([
            'moneyAccount', 'toMoneyAccount', 'category.parent', 'party', 'creator', 'attachments', 'recurringRule',
            'entries' => fn ($query) => $query->with('reverses'),
        ]);

        return view('livewire.transactions.show')->title($this->transaction->description);
    }
}
