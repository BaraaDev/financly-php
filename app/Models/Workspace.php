<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\WorkspaceType;
use App\Ledger\Exceptions\BaseCurrencyLocked;
use App\Models\Concerns\Auditable;
use Database\Factories\WorkspaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['type', 'name', 'base_currency', 'owner_id', 'archived_at'])]
class Workspace extends Model
{
    /** @use HasFactory<WorkspaceFactory> */
    use Auditable, HasFactory, HasUlids;

    protected static function booted(): void
    {
        static::updating(function (Workspace $workspace): void {
            if ($workspace->isDirty('base_currency') && $workspace->hasLedgerEntries()) {
                throw new BaseCurrencyLocked;
            }
        });

        static::saving(function (Workspace $workspace): void {
            $workspace->personal_owner_key = $workspace->type === WorkspaceType::Personal
                ? (string) $workspace->owner_id
                : null;
        });
    }

    /**
     * The ulid column is the public identifier; the numeric id stays the primary key.
     *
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
            'type' => WorkspaceType::class,
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return BelongsTo<Currency, $this>
     */
    public function baseCurrency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'base_currency', 'code');
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()->where('status', MembershipStatus::Active);
    }

    /**
     * @return HasMany<JournalEntry, $this>
     */
    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class)->withoutGlobalScope('workspace');
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<Attachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class);
    }

    /** @return HasMany<Debt, $this> */
    public function debts(): HasMany
    {
        return $this->hasMany(Debt::class);
    }

    /** @return HasMany<DebtPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(DebtPayment::class);
    }

    /** @return HasMany<Party, $this> */
    public function parties(): HasMany
    {
        return $this->hasMany(Party::class);
    }

    /** @return HasMany<MoneyAccount, $this> */
    public function moneyAccounts(): HasMany
    {
        return $this->hasMany(MoneyAccount::class);
    }

    public function hasLedgerEntries(): bool
    {
        return $this->journalEntries()->exists();
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id === $user->id;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function color(): string
    {
        return $this->type->color();
    }

    /**
     * @param  Builder<Workspace>  $query
     */
    public function scopeNotArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    protected function auditWorkspaceId(): ?int
    {
        return $this->id;
    }
}
