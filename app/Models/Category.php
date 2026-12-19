<?php

namespace App\Models;

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An income or expense category, backed one-to-one by an income or expense ledger account (FR-014).
 */
#[Fillable(['workspace_id', 'kind', 'parent_id', 'name_ar', 'name_en', 'icon', 'cost_behavior', 'ledger_account_id', 'system_key', 'sort_order', 'archived_at'])]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use Auditable, BelongsToWorkspace, HasFactory, HasUlids;

    /**
     * Icon keys offered for categories, with their SVG paths.
     *
     * @var array<string, string>
     */
    public const ICONS = [
        'briefcase' => 'M4 8h16v11H4zM9 8V5h6v3M4 13h16',
        'laptop' => 'M5 5h14v10H5zM3 19h18',
        'chart' => 'M4 19V9M10 19V5M16 19v-7M22 19H2',
        'bag' => 'M6 8h12l-1 12H7zM9 8a3 3 0 0 1 6 0',
        'fork-knife' => 'M7 3v8M5 3v5a2 2 0 0 0 4 0V3M7 11v10M17 3c-2 2-2 6 0 8v10',
        'bus' => 'M5 4h14v12H5zM5 11h14M8 16v3M16 16v3M8 13h.01M16 13h.01',
        'book' => 'M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2zM4 5v16',
        'heart' => 'M12 20s-7-4.5-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.5-7 10-7 10z',
        'home' => 'M3 10l9-6 9 6v10H3zM9 20v-6h6v6',
        'fuel' => 'M5 20V5a1 1 0 0 1 1-1h7a1 1 0 0 1 1 1v15M3 20h13M5 10h9M14 8l3 3v6a1 1 0 0 0 2 0V9',
        'gift' => 'M4 10h16v10H4zM2 7h20v3H2zM12 7v13M12 7c-2-4-6-3-5 0M12 7c2-4 6-3 5 0',
        'shirt' => 'M8 4l-5 3 2 4 3-1v10h8V10l3 1 2-4-5-3a4 4 0 0 1-8 0z',
        'phone' => 'M8 3h8a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM11 18h2',
        'store' => 'M4 9l1-5h14l1 5M4 9h16v11H4zM9 20v-5h6v5',
        'dots' => 'M5 12h.01M12 12h.01M19 12h.01',
    ];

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
            'kind' => CategoryKind::class,
            'cost_behavior' => CostBehavior::class,
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Category, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsTo<LedgerAccount, $this>
     */
    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function name(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_ar;
    }

    public function iconPath(): string
    {
        return self::ICONS[$this->icon] ?? self::ICONS['dots'];
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function isMain(): bool
    {
        return $this->parent_id === null;
    }

    /**
     * The main category this one rolls up into (FR-016).
     */
    public function rootId(): int
    {
        return $this->parent_id ?? $this->id;
    }

    /**
     * @param  Builder<Category>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /**
     * @param  Builder<Category>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('archived_at');
    }

    /**
     * @param  Builder<Category>  $query
     */
    public function scopeOfKind(Builder $query, CategoryKind $kind): void
    {
        $query->where('kind', $kind);
    }
}
