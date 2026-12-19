<?php

namespace App\Ledger;

use App\Enums\EntryKind;
use App\Enums\PeriodStatus;
use App\Enums\Side;
use App\Ledger\Exceptions\AlreadyReversed;
use App\Ledger\Exceptions\InvalidPostingAccount;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\Exceptions\PartyRequired;
use App\Ledger\Exceptions\PeriodClosed;
use App\Ledger\Exceptions\UnbalancedEntry;
use App\Models\FinancialPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceSequence;
use App\Support\Money\ExchangeRates;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The only way to write to the ledger. Every entry is balanced in base minor units, numbered without gaps,
 * dated inside an open period, keeps the exchange rates it used, and is never changed afterwards (FR-030 to FR-034).
 */
class LedgerPoster
{
    public function __construct(private ExchangeRates $rates) {}

    public function post(PostingRequest $request): JournalEntry
    {
        if (count($request->lines) < 2) {
            throw new InvalidArgumentException('An entry needs at least two lines.');
        }

        return DB::transaction(function () use ($request): JournalEntry {
            $workspace = $request->workspace;

            $resolved = array_map(fn (PostingLine $line): array => $this->resolveLine($workspace, $line, $request->postedOn), $request->lines);
            $resolved = $this->balance($workspace, $resolved);

            $this->ensurePeriodIsOpen($workspace, $request->postedOn);

            return $this->write($workspace, $request->postedOn, $request->description, $request->kind, $resolved, $request->actor, $request->source?->getMorphClass(), $request->source?->getKey());
        });
    }

    /**
     * Post the mirror image of an entry at its original rates and base amounts, so it cancels exactly.
     * The reversal keeps the original's source, so a record's history lists both.
     */
    public function reverse(JournalEntry $entry, CarbonImmutable $on, ?User $actor = null, ?string $description = null): JournalEntry
    {
        return DB::transaction(function () use ($entry, $on, $actor, $description): JournalEntry {
            $entry = JournalEntry::query()->withoutGlobalScope('workspace')->lockForUpdate()->findOrFail($entry->id);

            if ($entry->kind === EntryKind::Reversal || $entry->reversal()->withoutGlobalScope('workspace')->exists()) {
                throw AlreadyReversed::make();
            }

            $workspace = $entry->workspace;
            $this->ensurePeriodIsOpen($workspace, $on);

            $resolved = $entry->lines()->get()->map(fn (JournalLine $line): array => [
                'account' => $line->ledger_account_id,
                'party' => $line->party_id,
                'side' => $line->side->opposite(),
                'amount_minor' => $line->amount_minor,
                'currency' => $line->currency,
                'rate' => (string) $line->rate,
                'base_amount_minor' => $line->base_amount_minor,
                'memo' => $line->memo,
            ])->all();

            $reversal = $this->write(
                $workspace,
                $on,
                $description ?? __('ledger.reversal_of', ['number' => $entry->displayNumber()]),
                EntryKind::Reversal,
                $resolved,
                $actor,
                $entry->source_type,
                $entry->source_id,
                $entry->id,
            );

            return $reversal;
        });
    }

    public function trialBalance(Workspace $workspace, CarbonInterface $asOf): TrialBalance
    {
        $totals = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.workspace_id', $workspace->id)
            ->whereDate('journal_entries.posted_on', '<=', $asOf->toDateString())
            ->groupBy('journal_lines.ledger_account_id', 'journal_lines.side')
            ->selectRaw('journal_lines.ledger_account_id as account_id, journal_lines.side as side, sum(journal_lines.base_amount_minor) as total')
            ->get();

        $accounts = LedgerAccount::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->whereIn('id', $totals->pluck('account_id')->unique())
            ->orderBy('code')
            ->get();

        $rows = $accounts->map(function (LedgerAccount $account) use ($totals): array {
            $debit = (int) $totals->where('account_id', $account->id)->where('side', Side::Debit->value)->sum('total');
            $credit = (int) $totals->where('account_id', $account->id)->where('side', Side::Credit->value)->sum('total');

            return ['account' => $account, 'debit_minor' => $debit, 'credit_minor' => $credit];
        })->values()->all();

        return new TrialBalance($workspace->base_currency, $asOf, $rows);
    }

    /**
     * @return array{account: int, party: ?int, side: Side, amount_minor: int, currency: string, rate: string, base_amount_minor: int, memo: ?string}
     */
    private function resolveLine(Workspace $workspace, PostingLine $line, CarbonImmutable $on): array
    {
        $account = $line->account;

        if ($account->workspace_id !== $workspace->id || ! $account->is_postable || $account->isArchived()) {
            throw InvalidPostingAccount::for($account->name());
        }

        $currency = $line->amount->getCurrency()->getCurrencyCode();

        if ($account->currency !== null && $account->currency !== $currency) {
            throw InvalidPostingAccount::for($account->name());
        }

        if (! $line->amount->isPositive()) {
            throw new InvalidArgumentException('Line amounts must be positive.');
        }

        if ($line->party !== null && $line->party->workspace_id !== $workspace->id) {
            throw PartyRequired::for($account->name());
        }

        if ($line->party === null && $account->requiresParty()) {
            throw PartyRequired::for($account->name());
        }

        $rate = $line->rate
            ?? $this->rates->rateFor($workspace, $currency, $workspace->base_currency, $on)
            ?? throw new MissingExchangeRate($currency, $workspace->base_currency, $on->toDateString());

        $base = Money::of(
            $line->amount->getAmount()->multipliedBy($rate),
            $workspace->base_currency,
            roundingMode: RoundingMode::HalfEven,
        );

        return [
            'account' => $account->id,
            'party' => $line->party?->id,
            'side' => $line->side,
            'amount_minor' => $line->amount->getMinorAmount()->toInt(),
            'currency' => $currency,
            'rate' => (string) $rate->toScale(ExchangeRates::SCALE),
            'base_amount_minor' => $base->getMinorAmount()->toInt(),
            'memo' => $line->memo,
        ];
    }

    /**
     * Refuse unbalanced entries; a rounding difference of at most one minor unit on multi-currency entries goes to exchange differences.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function balance(Workspace $workspace, array $lines): array
    {
        $difference = $this->difference($lines);

        if ($difference === 0) {
            return $lines;
        }

        $currencies = array_unique(array_column($lines, 'currency'));
        $fxAccount = LedgerAccount::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('system_key', 'fx_gain_loss')
            ->first();

        if (abs($difference) <= 1 && count($currencies) > 1 && $fxAccount !== null) {
            $lines[] = [
                'account' => $fxAccount->id,
                'party' => null,
                'side' => $difference > 0 ? Side::Credit : Side::Debit,
                'amount_minor' => abs($difference),
                'currency' => $workspace->base_currency,
                'rate' => (string) BigDecimal::one()->toScale(ExchangeRates::SCALE),
                'base_amount_minor' => abs($difference),
                'memo' => __('ledger.rounding_memo'),
            ];

            return $lines;
        }

        throw new UnbalancedEntry(Money::ofMinor(abs($difference), $workspace->base_currency));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function difference(array $lines): int
    {
        $debits = 0;
        $credits = 0;

        foreach ($lines as $line) {
            if ($line['side'] === Side::Debit) {
                $debits += $line['base_amount_minor'];
            } else {
                $credits += $line['base_amount_minor'];
            }
        }

        return $debits - $credits;
    }

    private function ensurePeriodIsOpen(Workspace $workspace, CarbonImmutable $on): void
    {
        $period = $this->periodFor($workspace, $on);

        if ($period->status === PeriodStatus::Closed) {
            $reopeners = $workspace->owner->name;

            throw PeriodClosed::for($period, $reopeners);
        }
    }

    public function periodFor(Workspace $workspace, CarbonInterface $on): FinancialPeriod
    {
        $start = CarbonImmutable::parse($on)->startOfMonth();

        $period = FinancialPeriod::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->whereDate('starts_on', $start->toDateString())
            ->lockForUpdate()
            ->first();

        return $period ?? FinancialPeriod::query()->create([
            'workspace_id' => $workspace->id,
            'starts_on' => $start->toDateString(),
            'ends_on' => $start->endOfMonth()->toDateString(),
            'status' => PeriodStatus::Open,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function write(
        Workspace $workspace,
        CarbonImmutable $postedOn,
        string $description,
        EntryKind $kind,
        array $lines,
        ?User $actor,
        ?string $sourceType,
        mixed $sourceId,
        ?int $reversesId = null,
    ): JournalEntry {
        $entry = JournalEntry::query()->create([
            'workspace_id' => $workspace->id,
            'number' => $this->nextNumber($workspace),
            'posted_on' => $postedOn->toDateString(),
            'description' => mb_substr($description, 0, 255),
            'kind' => $kind,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'reverses_id' => $reversesId,
            'created_by' => $actor?->id,
        ]);

        foreach ($lines as $line) {
            JournalLine::query()->create([
                'journal_entry_id' => $entry->id,
                'workspace_id' => $workspace->id,
                'ledger_account_id' => $line['account'],
                'party_id' => $line['party'],
                'side' => $line['side'],
                'amount_minor' => $line['amount_minor'],
                'currency' => $line['currency'],
                'rate' => $line['rate'],
                'base_amount_minor' => $line['base_amount_minor'],
                'base_currency' => $workspace->base_currency,
                'memo' => $line['memo'],
            ]);
        }

        return $entry->load('lines');
    }

    private function nextNumber(Workspace $workspace): int
    {
        WorkspaceSequence::query()->insertOrIgnore([
            'workspace_id' => $workspace->id,
            'key' => 'journal_entry',
            'next_value' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $sequence = WorkspaceSequence::query()
            ->where('workspace_id', $workspace->id)
            ->where('key', 'journal_entry')
            ->lockForUpdate()
            ->firstOrFail();

        $number = $sequence->next_value;

        $sequence->update(['next_value' => $number + 1]);

        return $number;
    }
}
