<?php

namespace App\Actions\Debts;

use App\Enums\FollowUpChannel;
use App\Models\Debt;
use App\Models\DebtFollowUp;
use App\Models\User;
use Carbon\CarbonImmutable;

class LogFollowUp
{
    /**
     * Note a call, message, visit or reminder and when to follow up next (FR-016).
     */
    public function handle(Debt $debt, FollowUpChannel $channel, ?string $note = null, ?CarbonImmutable $nextFollowUpOn = null, ?User $actor = null): DebtFollowUp
    {
        return DebtFollowUp::query()->create([
            'workspace_id' => $debt->workspace_id,
            'debt_id' => $debt->id,
            'channel' => $channel,
            'note' => $note,
            'next_follow_up_on' => $nextFollowUpOn?->toDateString(),
            'created_by' => $actor?->id,
        ]);
    }
}
