<?php

namespace App\Actions\Recurring;

use App\Models\RecurringRule;
use Illuminate\Validation\ValidationException;

/**
 * Pause, resume and stop a recurring rule.
 */
class ManageRule
{
    public function pause(RecurringRule $rule, string $reason = 'user'): void
    {
        $rule->update(['paused_at' => now(), 'pause_reason' => $reason]);
    }

    /**
     * Resuming is refused while the account or category is still archived (FR-024). Missed dates are caught up on the next run.
     */
    public function resume(RecurringRule $rule): void
    {
        if (($reason = RecurringTemplate::blockingReason($rule)) !== null) {
            throw ValidationException::withMessages(['rule' => __('recurring.errors.still_blocked', ['reason' => __('recurring.pause_reasons.'.$reason)])]);
        }

        $rule->update(['paused_at' => null, 'pause_reason' => null]);
    }

    public function stop(RecurringRule $rule): void
    {
        $rule->update(['finished_at' => now(), 'next_due_on' => null]);
    }

    /**
     * Pause every running rule that uses an account or category that was just archived.
     */
    public static function pauseRulesUsing(string $field, string $ulid, string $reason): void
    {
        RecurringRule::query()
            ->running()
            ->get()
            ->filter(fn (RecurringRule $rule): bool => ($rule->template[$field] ?? null) === $ulid)
            ->each(fn (RecurringRule $rule) => $rule->update(['paused_at' => now(), 'pause_reason' => $reason]));
    }
}
