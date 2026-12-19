<?php

namespace App\Livewire\Recurring;

use App\Actions\Recurring\ApproveOccurrence;
use App\Actions\Recurring\ManageRule;
use App\Actions\Recurring\SkipOccurrence;
use App\Enums\OccurrenceStatus;
use App\Ledger\Exceptions\LedgerException;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Waiting entries to approve, edit or skip, and the recurring rules with pause, resume and stop (FR-023, FR-024).
 */
class Panel extends Component
{
    public Workspace $workspace;

    public bool $waitingOnly = false;

    public function approve(int $occurrenceId, ApproveOccurrence $approveOccurrence): void
    {
        $this->authorize('create', Transaction::class);
        $occurrence = $this->occurrence($occurrenceId);

        try {
            $transaction = $approveOccurrence->handle($occurrence, actor: Auth::user());
        } catch (LedgerException|ValidationException $exception) {
            $this->addError('recurring', $exception->getMessage());

            return;
        }

        $this->refresh();
        $this->dispatch('transaction-saved', transaction: $transaction->ulid);
        $this->dispatch('toast', message: __('recurring.approved', ['description' => $transaction->description]));
    }

    public function editThenApprove(int $occurrenceId): void
    {
        $this->authorize('create', Transaction::class);

        $this->dispatch('open-transaction-form', occurrence: $this->occurrence($occurrenceId)->id);
    }

    public function skip(int $occurrenceId, SkipOccurrence $skipOccurrence): void
    {
        $this->authorize('create', Transaction::class);
        $occurrence = $this->occurrence($occurrenceId);

        $skipOccurrence->handle($occurrence, Auth::user());

        $this->refresh();
        $this->dispatch('toast', message: __('recurring.skipped', ['description' => $occurrence->rule->template['description'] ?? '']));
    }

    public function pause(string $ulid, ManageRule $manageRule): void
    {
        $rule = $this->rule($ulid);
        $this->authorize('update', $rule);

        $manageRule->pause($rule);
        $this->refresh();
    }

    public function resume(string $ulid, ManageRule $manageRule): void
    {
        $rule = $this->rule($ulid);
        $this->authorize('update', $rule);

        try {
            $manageRule->resume($rule);
        } catch (ValidationException $exception) {
            $this->addError('recurring', $exception->getMessage());

            return;
        }

        $this->refresh();
    }

    public function stop(string $ulid, ManageRule $manageRule): void
    {
        $rule = $this->rule($ulid);
        $this->authorize('update', $rule);

        $manageRule->stop($rule);
        $this->refresh();
    }

    #[On('transaction-saved')]
    public function refresh(): void
    {
        unset($this->waiting, $this->rules);
    }

    /**
     * @return Collection<int, RecurringOccurrence>
     */
    #[Computed]
    public function waiting(): Collection
    {
        return RecurringOccurrence::query()->with('rule')->waiting()->orderBy('due_on')->get();
    }

    /**
     * @return Collection<int, RecurringRule>
     */
    #[Computed]
    public function rules(): Collection
    {
        return $this->waitingOnly ? collect() : RecurringRule::query()->whereNull('finished_at')->orderBy('next_due_on')->get();
    }

    private function occurrence(int $id): RecurringOccurrence
    {
        $occurrence = RecurringOccurrence::query()->with('rule')->findOrFail($id);

        abort_unless($occurrence->status === OccurrenceStatus::Waiting, 404);

        return $occurrence;
    }

    private function rule(string $ulid): RecurringRule
    {
        return RecurringRule::query()->where('ulid', $ulid)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.recurring.panel');
    }
}
