<?php

namespace App\Actions\Recurring;

use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\OccurrenceStatus;
use App\Models\RecurringOccurrence;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveOccurrence
{
    public function __construct(private RecordTransaction $recordTransaction) {}

    /**
     * Record a waiting entry, as it is or edited first (FR-023).
     */
    public function handle(RecurringOccurrence $occurrence, ?TransactionData $edited = null, ?User $actor = null): Transaction
    {
        return DB::transaction(function () use ($occurrence, $edited, $actor): Transaction {
            $occurrence = RecurringOccurrence::query()->withoutGlobalScope('workspace')->lockForUpdate()->findOrFail($occurrence->id);

            if ($occurrence->status !== OccurrenceStatus::Waiting) {
                throw ValidationException::withMessages(['occurrence' => __('recurring.errors.not_waiting')]);
            }

            $rule = $occurrence->rule()->withoutGlobalScope('workspace')->sole();
            $data = $edited ?? RecurringTemplate::dataFor($rule, CarbonImmutable::parse($occurrence->due_on->toDateString()));

            $transaction = $this->recordTransaction->handle($rule->workspace, $data, $actor, recurringRule: $rule);

            $occurrence->update([
                'status' => OccurrenceStatus::Recorded,
                'transaction_id' => $transaction->id,
                'decided_by' => $actor?->id,
                'decided_at' => now(),
            ]);

            return $transaction;
        });
    }
}
