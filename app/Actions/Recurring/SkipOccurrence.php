<?php

namespace App\Actions\Recurring;

use App\Enums\OccurrenceStatus;
use App\Models\RecurringOccurrence;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SkipOccurrence
{
    /**
     * Let a due date pass without recording; the rule has already moved to its next date (US7-AS2).
     */
    public function handle(RecurringOccurrence $occurrence, ?User $actor = null): void
    {
        if ($occurrence->status !== OccurrenceStatus::Waiting) {
            throw ValidationException::withMessages(['occurrence' => __('recurring.errors.not_waiting')]);
        }

        $occurrence->update(['status' => OccurrenceStatus::Skipped, 'decided_by' => $actor?->id, 'decided_at' => now()]);
    }
}
