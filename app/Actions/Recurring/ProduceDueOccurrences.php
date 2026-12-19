<?php

namespace App\Actions\Recurring;

use App\Actions\Transactions\RecordTransaction;
use App\Enums\OccurrenceStatus;
use App\Enums\RecurrenceMode;
use App\Ledger\Exceptions\LedgerException;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Support\CurrentWorkspace;
use App\Support\Finance\RecurrenceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ProduceDueOccurrences
{
    public function __construct(private RecordTransaction $recordTransaction) {}

    /**
     * Create every occurrence due up to today exactly once, however often this runs (FR-022, SC-004).
     * Returns how many occurrences were created.
     */
    public function handle(CarbonImmutable $today): int
    {
        $created = 0;

        RecurringRule::query()
            ->withoutGlobalScope('workspace')
            ->running()
            ->whereNotNull('next_due_on')
            ->whereDate('next_due_on', '<=', $today->toDateString())
            ->orderBy('id')
            ->each(function (RecurringRule $rule) use ($today, &$created): void {
                $created += $this->runRule($rule, $today);
            });

        return $created;
    }

    public function runRule(RecurringRule $rule, CarbonImmutable $today): int
    {
        $current = app(CurrentWorkspace::class);
        $previous = [$current->workspace(), $current->membership()];
        $current->set($rule->workspace);

        try {
            return DB::transaction(function () use ($rule, $today): int {
                $rule = RecurringRule::query()->withoutGlobalScope('workspace')->lockForUpdate()->findOrFail($rule->id);

                if ($rule->isPaused() || $rule->isFinished()) {
                    return 0;
                }

                if (($reason = RecurringTemplate::blockingReason($rule)) !== null) {
                    $rule->update(['paused_at' => now(), 'pause_reason' => $reason]);

                    return 0;
                }

                $created = 0;

                while ($rule->next_due_on !== null && $rule->next_due_on->toDateString() <= $today->toDateString()) {
                    $created += $this->produce($rule, $rule->occurrences_count, CarbonImmutable::parse($rule->next_due_on->toDateString()));

                    $produced = $rule->occurrences_count + 1;
                    $next = RecurrenceSchedule::nextDueAfter($rule, $produced);
                    $rule->update([
                        'occurrences_count' => $produced,
                        'next_due_on' => $next?->toDateString(),
                        'finished_at' => $next === null ? now() : null,
                    ]);
                }

                return $created;
            });
        } finally {
            $previous[0] !== null ? $current->set(...$previous) : $current->clear();
        }
    }

    private function produce(RecurringRule $rule, int $sequence, CarbonImmutable $dueOn): int
    {
        $exists = RecurringOccurrence::query()->withoutGlobalScope('workspace')
            ->where('recurring_rule_id', $rule->id)
            ->whereDate('due_on', $dueOn->toDateString())
            ->exists();

        if ($exists) {
            return 0;
        }

        $occurrence = RecurringOccurrence::query()->create([
            'workspace_id' => $rule->workspace_id,
            'recurring_rule_id' => $rule->id,
            'sequence' => $sequence,
            'due_on' => $dueOn->toDateString(),
            'status' => OccurrenceStatus::Waiting,
        ]);

        if ($rule->mode === RecurrenceMode::Automatic) {
            try {
                $transaction = DB::transaction(fn () => $this->recordTransaction->handle(
                    $rule->workspace,
                    RecurringTemplate::dataFor($rule, $dueOn),
                    $rule->creator,
                    recurringRule: $rule,
                ));

                $occurrence->update(['status' => OccurrenceStatus::Recorded, 'transaction_id' => $transaction->id, 'decided_at' => now()]);
            } catch (LedgerException) {
                // A closed period or a missing rate leaves the entry waiting for a person to decide.
            }
        }

        return 1;
    }
}
