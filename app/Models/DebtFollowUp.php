<?php

namespace App\Models;

use App\Enums\FollowUpChannel;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\DebtFollowUpFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A call, message, visit or reminder about a debt, with the date to follow up next (FR-016).
 */
#[Fillable(['workspace_id', 'debt_id', 'channel', 'note', 'next_follow_up_on', 'created_by'])]
class DebtFollowUp extends Model
{
    /** @use HasFactory<DebtFollowUpFactory> */
    use Auditable, BelongsToWorkspace, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'channel' => FollowUpChannel::class,
            'next_follow_up_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<Debt, $this>
     */
    public function debt(): BelongsTo
    {
        return $this->belongsTo(Debt::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
