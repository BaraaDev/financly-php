<?php

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\TransactionKind;
use App\Jobs\EmbedTransaction;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToWorkspace;
use App\Support\Finance\Clock;
use App\Support\Search\Embeddings;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Income, an expense or a transfer. Always posted to the ledger through App\Actions\Transactions (specs/004 contracts/posting-rules.md).
 */
#[Fillable([
    'workspace_id', 'kind', 'occurred_on', 'amount_minor', 'currency', 'money_account_id', 'to_money_account_id',
    'to_amount_minor', 'to_currency', 'category_id', 'party_id', 'description', 'note', 'rate', 'base_amount_minor',
    'base_currency', 'journal_entry_id', 'recurring_rule_id', 'client_request_id', 'request_fingerprint', 'version', 'attachments_count',
    'created_by', 'updated_by',
])]
class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use Auditable, BelongsToWorkspace, HasFactory, HasUlids, SoftDeletes;

    /**
     * The attributes whose text is embedded for search by meaning.
     */
    private const EMBEDDED_ATTRIBUTES = ['description', 'note', 'category_id', 'party_id'];

    /**
     * Keep the embedding in step with the transaction's text, once the save is committed.
     * The built-in dictionary reads the text at once; an embeddings endpoint is asked from the queue.
     */
    protected static function booted(): void
    {
        static::saved(function (Transaction $transaction): void {
            $embeddings = app(Embeddings::class);
            $textChanged = $transaction->wasRecentlyCreated || $transaction->wasChanged(self::EMBEDDED_ATTRIBUTES);

            if ($textChanged && $embeddings->enabled()) {
                EmbedTransaction::dispatch($transaction->id)
                    ->onConnection($embeddings->usesEndpoint() ? null : 'sync')
                    ->afterCommit();
            }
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
            'kind' => TransactionKind::class,
            'occurred_on' => 'immutable_date',
            'amount' => MoneyCast::class.':amount_minor,currency',
            'to_amount' => MoneyCast::class.':to_amount_minor,to_currency',
            'base_amount' => MoneyCast::class.':base_amount_minor,base_currency',
            'rate' => 'decimal:10',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<MoneyAccount, $this>
     */
    public function moneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class);
    }

    /**
     * @return BelongsTo<MoneyAccount, $this>
     */
    public function toMoneyAccount(): BelongsTo
    {
        return $this->belongsTo(MoneyAccount::class, 'to_money_account_id');
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /**
     * The entry that currently represents this transaction in the ledger.
     *
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * Every entry this transaction ever caused: the original, reversals and corrections, oldest first.
     *
     * @return MorphMany<JournalEntry, $this>
     */
    public function entries(): MorphMany
    {
        return $this->morphMany(JournalEntry::class, 'source')->orderBy('number');
    }

    /**
     * @return MorphMany<Attachment, $this>
     */
    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->orderBy('id');
    }

    /**
     * @return HasOne<TransactionEmbedding, $this>
     */
    public function embedding(): HasOne
    {
        return $this->hasOne(TransactionEmbedding::class);
    }

    /**
     * @return BelongsTo<RecurringRule, $this>
     */
    public function recurringRule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Dated in the future: shown as scheduled and not yet in balances.
     */
    public function isScheduled(): bool
    {
        return $this->occurred_on->toDateString() > Clock::today()->toDateString();
    }

    public function isTransfer(): bool
    {
        return $this->kind === TransactionKind::Transfer;
    }

    /**
     * Received ÷ sent for transfers between two currencies, e.g. 48.50 for USD 100 → EGP 4,850 (US3-AS2).
     */
    public function impliedRate(): ?BigDecimal
    {
        if (! $this->isTransfer() || $this->to_currency === null || $this->to_currency === $this->currency) {
            return null;
        }

        return $this->to_amount->getAmount()->dividedBy($this->amount->getAmount(), 4, RoundingMode::HalfEven);
    }
}
