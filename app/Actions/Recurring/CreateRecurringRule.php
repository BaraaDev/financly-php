<?php

namespace App\Actions\Recurring;

use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\OccurrenceStatus;
use App\Enums\RecurrenceEnd;
use App\Enums\RecurrenceFrequency;
use App\Enums\RecurrenceMode;
use App\Exceptions\RecurringReplay;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Finance\RecurrenceSchedule;
use App\Support\Finance\RequestFingerprint;
use Illuminate\Support\Facades\DB;

class CreateRecurringRule
{
    public function __construct(private RecordTransaction $recordTransaction) {}

    /**
     * Record the first transaction now and repeat it from its date (FR-021). The first one counts as occurrence 0.
     *
     * @param  array{frequency: string, interval?: ?int, end_mode: string, ends_on?: ?string, max_occurrences?: ?int, mode: string}  $repeat
     */
    public function handle(Workspace $workspace, TransactionData $data, array $repeat, ?User $actor = null, ?string $clientRequestId = null): Transaction
    {
        if ($clientRequestId !== null) {
            $fingerprint = RequestFingerprint::transaction($data, $actor?->id, $repeat);
            $existing = $this->recordTransaction->replay($workspace, $clientRequestId, $fingerprint);
            if ($existing !== null) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($workspace, $data, $repeat, $actor, $clientRequestId): Transaction {
                $endMode = RecurrenceEnd::from($repeat['end_mode']);

                $rule = RecurringRule::query()->create([
                    'workspace_id' => $workspace->id,
                    'template' => RecurringTemplate::from($data),
                    'frequency' => RecurrenceFrequency::from($repeat['frequency']),
                    'interval' => max(1, (int) ($repeat['interval'] ?? 1)),
                    'starts_on' => $data->occurredOn->toDateString(),
                    'end_mode' => $endMode,
                    'ends_on' => $endMode === RecurrenceEnd::OnDate ? $repeat['ends_on'] : null,
                    'max_occurrences' => $endMode === RecurrenceEnd::AfterCount ? (int) $repeat['max_occurrences'] : null,
                    'mode' => RecurrenceMode::from($repeat['mode']),
                    'occurrences_count' => 1,
                    'created_by' => $actor?->id,
                ]);

                $next = RecurrenceSchedule::nextDueAfter($rule, 1);
                $rule->update(['next_due_on' => $next?->toDateString(), 'finished_at' => $next === null ? now() : null]);

                $transaction = $this->recordTransaction->handle($workspace, $data, $actor, $clientRequestId, $rule, $repeat);
                if (! $transaction->wasRecentlyCreated) {
                    throw new RecurringReplay;
                }

                RecurringOccurrence::query()->create([
                    'workspace_id' => $workspace->id,
                    'recurring_rule_id' => $rule->id,
                    'sequence' => 0,
                    'due_on' => $data->occurredOn->toDateString(),
                    'status' => OccurrenceStatus::Recorded,
                    'transaction_id' => $transaction->id,
                    'decided_by' => $actor?->id,
                    'decided_at' => now(),
                ]);

                return $transaction;
            });
        } catch (RecurringReplay $exception) {
            return $this->recordTransaction->replay($workspace, $clientRequestId, $fingerprint) ?? throw $exception;
        }
    }
}
