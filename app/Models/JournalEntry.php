<?php

namespace App\Models;

use App\Enums\EntryKind;
use App\Ledger\Exceptions\ImmutableEntry;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A posted, balanced, immutable journal entry. Only App\Ledger\LedgerPoster creates entries (FR-030, FR-031).
 */
#[Fillable(['workspace_id', 'number', 'posted_on', 'description', 'kind', 'source_type', 'source_id', 'reverses_id', 'created_by'])]
class JournalEntry extends Model
{
    use Auditable, BelongsToWorkspace, HasUlids;

    protected static function booted(): void
    {
        static::updating(fn () => throw new ImmutableEntry);
        static::deleting(fn () => throw new ImmutableEntry);
    }

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'posted_on' => 'immutable_date',
            'kind' => EntryKind::class,
        ];
    }

    /**
     * @return HasMany<JournalLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /**
     * @return HasOne<JournalEntry, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function displayNumber(): string
    {
        return 'JE-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }
}
