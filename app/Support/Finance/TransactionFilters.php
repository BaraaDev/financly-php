<?php

namespace App\Support\Finance;

use App\Enums\TransactionKind;
use App\Models\Category;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\Workspace;
use App\Support\NameNormalizer;
use App\Support\Search\Embeddings;
use Brick\Math\Exception\MathException;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * One definition of "the current filter", shared by the transactions page, the CSV export and the API,
 * so all three always return the same rows (FR-017 to FR-020, specs/004 research R6).
 */
final readonly class TransactionFilters
{
    private const SHORTEST_MEANINGFUL_TERM = 3;

    public function __construct(
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?TransactionKind $kind = null,
        public ?string $account = null,
        public ?string $category = null,
        public ?string $party = null,
        public bool $recurring = false,
        public bool $attachments = false,
        public ?string $q = null,
        public ?string $clientRequestId = null,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        $from = filled($input['from'] ?? null) ? CarbonImmutable::parse($input['from']) : null;
        $to = filled($input['to'] ?? null) ? CarbonImmutable::parse($input['to']) : null;

        if (filled($input['month'] ?? null)) {
            $from = CarbonImmutable::parse($input['month'].'-01');
            $to = $from->endOfMonth()->startOfDay();
        }

        return new self(
            from: $from,
            to: $to,
            kind: TransactionKind::tryFrom((string) ($input['kind'] ?? '')),
            account: filled($input['account'] ?? $input['money_account'] ?? null) ? (string) ($input['account'] ?? $input['money_account']) : null,
            category: filled($input['category'] ?? null) ? (string) $input['category'] : null,
            party: filled($input['party'] ?? null) ? (string) $input['party'] : null,
            recurring: filter_var($input['recurring'] ?? false, FILTER_VALIDATE_BOOLEAN),
            attachments: filter_var($input['attachments'] ?? $input['has_attachments'] ?? false, FILTER_VALIDATE_BOOLEAN),
            q: filled($input['q'] ?? null) ? trim((string) $input['q']) : null,
        );
    }

    /**
     * @return array<string, array<mixed>>
     */
    public static function rules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'kind' => ['nullable', Rule::enum(TransactionKind::class)],
            'account' => ['nullable', 'string', 'max:40'],
            'money_account' => ['nullable', 'string', 'max:40'],
            'category' => ['nullable', 'string', 'max:40'],
            'party' => ['nullable', 'string', 'max:40'],
            'recurring' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'boolean'],
            'has_attachments' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:160'],
        ];
    }

    /**
     * Matching transactions, without ordering. Without a workspace, the current workspace's scope applies.
     *
     * @return Builder<Transaction>
     */
    public function query(?Workspace $workspace = null, bool $withKind = true): Builder
    {
        $query = Transaction::query()->when($workspace, fn (Builder $query) => $query->where('transactions.workspace_id', $workspace->id));

        if ($this->clientRequestId !== null) {
            return $query->where('transactions.client_request_id', $this->clientRequestId);
        }

        $query->when($this->from, fn (Builder $query) => $query->whereDate('transactions.occurred_on', '>=', $this->from->toDateString()))
            ->when($this->to, fn (Builder $query) => $query->whereDate('transactions.occurred_on', '<=', $this->to->toDateString()))
            ->when($withKind && $this->kind, fn (Builder $query) => $query->where('transactions.kind', $this->kind))
            ->when($this->recurring, fn (Builder $query) => $query->whereNotNull('transactions.recurring_rule_id'))
            ->when($this->attachments, fn (Builder $query) => $query->where('transactions.attachments_count', '>', 0));

        if ($this->account !== null) {
            $id = MoneyAccount::query()->where('ulid', $this->account)->value('id') ?? 0;
            $query->where(fn (Builder $query) => $query->where('transactions.money_account_id', $id)->orWhere('transactions.to_money_account_id', $id));
        }

        if ($this->category !== null) {
            $category = Category::query()->where('ulid', $this->category)->first();
            $ids = $category ? Category::query()->where('parent_id', $category->id)->pluck('id')->push($category->id) : collect([0]);
            $query->whereIn('transactions.category_id', $ids);
        }

        if ($this->party !== null) {
            $query->where('transactions.party_id', Party::query()->where('ulid', $this->party)->value('id') ?? 0);
        }

        if ($this->q !== null) {
            $this->applySearch($query, $this->q);
        }

        return $query;
    }

    /**
     * Income, expenses, net and transfers in the base currency (FR-019).
     *
     * @return array{income: Money, expenses: Money, net: Money, transfers: Money}
     */
    public function summary(Workspace $workspace): array
    {
        $totals = $this->query($workspace)
            ->groupBy('transactions.kind')
            ->selectRaw('transactions.kind as kind, sum(transactions.base_amount_minor) as total')
            ->pluck('total', 'kind');

        $money = fn (string $kind): Money => Money::ofMinor((int) ($totals[$kind] ?? 0), $workspace->base_currency);
        $income = $money(TransactionKind::Income->value);
        $expenses = $money(TransactionKind::Expense->value);

        return [
            'income' => $income,
            'expenses' => $expenses,
            'net' => $income->minus($expenses),
            'transfers' => $money(TransactionKind::Transfer->value),
        ];
    }

    /**
     * Counts per kind for the type chips; the kind filter itself is ignored so every chip keeps its number.
     *
     * @return array{all: int, income: int, expense: int, transfer: int}
     */
    public function counts(?Workspace $workspace = null): array
    {
        $counts = $this->query($workspace, withKind: false)
            ->groupBy('transactions.kind')
            ->selectRaw('transactions.kind as kind, count(*) as total')
            ->pluck('total', 'kind');

        return [
            'all' => (int) $counts->sum(),
            'income' => (int) ($counts[TransactionKind::Income->value] ?? 0),
            'expense' => (int) ($counts[TransactionKind::Expense->value] ?? 0),
            'transfer' => (int) ($counts[TransactionKind::Transfer->value] ?? 0),
        ];
    }

    /**
     * Each day's income minus expenses in the base currency, over the whole day even when it spans two pages.
     *
     * @param  list<string>  $dates
     * @return array<string, Money>
     */
    public function dayNets(Workspace $workspace, array $dates): array
    {
        if ($dates === []) {
            return [];
        }

        sort($dates);

        $rows = $this->query($workspace)
            ->whereDate('transactions.occurred_on', '>=', $dates[0])
            ->whereDate('transactions.occurred_on', '<=', end($dates))
            ->groupBy('transactions.occurred_on')
            ->selectRaw("transactions.occurred_on as day,
                sum(case when transactions.kind = 'income' then transactions.base_amount_minor when transactions.kind = 'expense' then -transactions.base_amount_minor else 0 end) as net")
            ->get();

        $nets = [];

        foreach ($rows as $row) {
            $nets[CarbonImmutable::parse($row->day)->toDateString()] = Money::ofMinor((int) $row->net, $workspace->base_currency);
        }

        return array_intersect_key($nets, array_flip($dates));
    }

    /**
     * The active filters as query-string values, for links such as the export.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
            'kind' => $this->kind?->value,
            'account' => $this->account,
            'category' => $this->category,
            'party' => $this->party,
            'recurring' => $this->recurring ? '1' : null,
            'attachments' => $this->attachments ? '1' : null,
            'q' => $this->q,
        ], fn (?string $value): bool => $value !== null);
    }

    /**
     * Description, the linked person's name, an exact amount ("1240" finds 1,240.00),
     * or a close meaning ("أكل" finds "مطعم") when search by meaning is on.
     *
     * @param  Builder<Transaction>  $query
     */
    private function applySearch(Builder $query, string $term): void
    {
        $normalized = NameNormalizer::normalize($term);
        $amountMinor = $this->amountMinor($term);
        $partyIds = Party::query()->where('normalized_name', 'like', '%'.$normalized.'%')->pluck('id');
        $meaning = $amountMinor === null ? $this->meaningOf($query, $term) : null;

        $query->where(function (Builder $query) use ($term, $amountMinor, $partyIds, $meaning): void {
            $query->where('transactions.description', 'like', '%'.$term.'%')
                ->orWhereIn('transactions.party_id', $partyIds);

            if ($amountMinor !== null) {
                $query->orWhere('transactions.amount_minor', $amountMinor)->orWhere('transactions.to_amount_minor', $amountMinor);
            }

            if ($meaning !== null) {
                $query->orWhereHas('embedding', fn (Builder $query) => $query->whereVectorSimilarTo(
                    'transaction_embeddings.embedding', $meaning, (float) config('financly.semantic_search.min_similarity'), order: false,
                ));
            }
        });
    }

    /**
     * The term as a vector, or null when there is nothing to compare it with:
     * a term too short to mean anything, a database without vectors, or an embeddings endpoint that is off or down.
     *
     * @param  Builder<Transaction>  $query
     * @return list<float>|null
     */
    private function meaningOf(Builder $query, string $term): ?array
    {
        if (mb_strlen($term) < self::SHORTEST_MEANINGFUL_TERM || $query->getConnection()->getDriverName() !== 'pgsql') {
            return null;
        }

        return app(Embeddings::class)->forQuery($term);
    }

    private function amountMinor(string $term): ?int
    {
        $plain = str_replace([',', ' '], '', $term);

        if (preg_match('/^\d+(\.\d{1,2})?$/', $plain) !== 1) {
            return null;
        }

        try {
            return Money::of($plain, 'EGP')->getMinorAmount()->toInt();
        } catch (MathException) {
            return null;
        }
    }
}
