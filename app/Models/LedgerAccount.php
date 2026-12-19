<?php

namespace App\Models;

use App\Enums\LedgerAccountType;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\LedgerAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['workspace_id', 'code', 'name_ar', 'name_en', 'type', 'parent_id', 'currency', 'system_key', 'is_postable', 'archived_at'])]
class LedgerAccount extends Model
{
    /** @use HasFactory<LedgerAccountFactory> */
    use Auditable, BelongsToWorkspace, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LedgerAccountType::class,
            'is_postable' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<LedgerAccount, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function name(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_ar;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Receivable and payable accounts (and their sub-accounts) need a party on every line.
     */
    public function requiresParty(): bool
    {
        $keys = ['receivables', 'payables'];

        return in_array($this->system_key, $keys, true)
            || in_array($this->parent?->system_key, $keys, true);
    }

    public function hasLines(): bool
    {
        return $this->lines()->exists();
    }

    /**
     * @param  Builder<LedgerAccount>  $query
     */
    public function scopePostable(Builder $query): void
    {
        $query->where('is_postable', true)->whereNull('archived_at');
    }
}
