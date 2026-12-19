<?php

namespace App\Models;

use App\Enums\PartyKind;
use App\Enums\PartyRole;
use App\Ledger\Exceptions\PartyHasHistory;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\NameNormalizer;
use Database\Factories\PartyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['workspace_id', 'kind', 'name', 'roles', 'phone', 'email', 'notes', 'user_id', 'archived_at'])]
class Party extends Model
{
    /** @use HasFactory<PartyFactory> */
    use Auditable, BelongsToWorkspace, HasFactory, HasUlids;

    protected static function booted(): void
    {
        static::deleting(function (Party $party): void {
            if ($party->hasLedgerLines()) {
                throw new PartyHasHistory;
            }
        });

        static::saving(function (Party $party): void {
            $party->normalized_name = NameNormalizer::normalize($party->name);
            $party->phone = NameNormalizer::phone($party->phone);
            $party->email = $party->email !== null ? mb_strtolower(trim($party->email)) : null;
        });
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
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => PartyKind::class,
            'roles' => AsEnumCollection::of(PartyRole::class),
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasLedgerLines(): bool
    {
        return JournalLine::query()->where('party_id', $this->id)->exists();
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * @param  Builder<Party>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $term = trim((string) $term);

        if ($term === '') {
            return;
        }

        $normalized = NameNormalizer::normalize($term);

        $query->where(function (Builder $query) use ($normalized, $term): void {
            $query->where('normalized_name', 'like', '%'.$normalized.'%')
                ->orWhere('email', 'like', '%'.mb_strtolower($term).'%')
                ->orWhere('phone', 'like', '%'.(NameNormalizer::phone($term) ?? $term).'%');
        });
    }

    /**
     * @param  Builder<Party>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<Party>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    /**
     * @param  Builder<Party>  $query
     */
    public function scopeWithRole(Builder $query, PartyRole $role): void
    {
        $query->whereJsonContains('roles', $role->value);
    }
}
