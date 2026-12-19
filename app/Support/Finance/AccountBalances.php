<?php

namespace App\Support\Finance;

use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use App\Support\Money\ExchangeRates;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Balances of money accounts read straight from the ledger, as of a date (FR-002, FR-004, specs/004 research R2).
 */
class AccountBalances
{
    private CarbonImmutable $asOf;

    public function __construct(private Workspace $workspace, ?CarbonImmutable $asOf = null)
    {
        $this->asOf = $asOf ?? Clock::today();
    }

    public static function for(Workspace $workspace, ?CarbonImmutable $asOf = null): self
    {
        return new self($workspace, $asOf);
    }

    /**
     * @param  Collection<int, MoneyAccount>  $accounts
     * @return Collection<int, AccountBalance> keyed by money account id
     */
    public function of(Collection $accounts): Collection
    {
        $totals = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.workspace_id', $this->workspace->id)
            ->whereIn('journal_lines.ledger_account_id', $accounts->pluck('ledger_account_id'))
            ->whereDate('journal_entries.posted_on', '<=', $this->asOf->toDateString())
            ->groupBy('journal_lines.ledger_account_id')
            ->selectRaw("journal_lines.ledger_account_id as account_id,
                sum(case when journal_lines.side = 'debit' then journal_lines.amount_minor else -journal_lines.amount_minor end) as balance_minor,
                sum(case when journal_lines.side = 'debit' then journal_lines.base_amount_minor else -journal_lines.base_amount_minor end) as base_minor,
                max(journal_entries.posted_on) as last_posted_on")
            ->get()
            ->keyBy('account_id');

        $rates = app(ExchangeRates::class);
        $base = $this->workspace->base_currency;

        $ratesByCurrency = $accounts->pluck('currency')->unique()->mapWithKeys(fn (string $currency): array => [
            $currency => $rates->latestOnOrBefore($this->workspace, $currency, $base, $this->asOf),
        ]);

        return $accounts->mapWithKeys(function (MoneyAccount $account) use ($totals, $ratesByCurrency, $base): array {
            $row = $totals->get($account->ledger_account_id);
            $balance = Money::ofMinor((int) ($row->balance_minor ?? 0), $account->currency);
            $rate = $ratesByCurrency->get($account->currency);

            return [$account->id => new AccountBalance(
                account: $account,
                balance: $balance,
                recordedBaseValue: Money::ofMinor((int) ($row->base_minor ?? 0), $base),
                rate: $rate,
                currentBaseValue: $rate === null ? null : Money::of($balance->getAmount()->multipliedBy($rate->rate), $base, roundingMode: RoundingMode::HalfEven),
                lastActivityOn: isset($row->last_posted_on) ? CarbonImmutable::parse($row->last_posted_on) : null,
            )];
        });
    }

    /**
     * Balances of every account of the workspace, archived ones included.
     *
     * @return Collection<int, AccountBalance>
     */
    public function all(): Collection
    {
        return $this->of(MoneyAccount::query()->withoutGlobalScope('workspace')->where('workspace_id', $this->workspace->id)->ordered()->get());
    }

    public function balanceOf(MoneyAccount $account): AccountBalance
    {
        return $this->of(collect([$account]))->sole();
    }

    /**
     * Money available across active non-card accounts, at the latest rates. Accounts without a rate are left out and named.
     *
     * @param  Collection<int, AccountBalance>  $balances
     * @return array{value: Money, accounts: int, currencies: int, excluded: Collection<int, AccountBalance>}
     */
    public function available(Collection $balances): array
    {
        $counted = $balances->filter(fn (AccountBalance $balance): bool => $balance->countsAsAvailable());
        $excluded = $counted->filter(fn (AccountBalance $balance): bool => $balance->rateMissing())->values();
        $included = $counted->reject(fn (AccountBalance $balance): bool => $balance->rateMissing());

        return [
            'value' => $included->reduce(
                fn (Money $sum, AccountBalance $balance): Money => $sum->plus($balance->currentBaseValue),
                Money::zero($this->workspace->base_currency),
            ),
            'accounts' => $counted->count(),
            'currencies' => $counted->map(fn (AccountBalance $balance): string => $balance->account->currency)->unique()->count(),
            'excluded' => $excluded,
        ];
    }

    /**
     * The balance at the end of each of the last weeks, oldest first (artboard 28 side panel).
     *
     * @return list<array{ends_on: CarbonImmutable, balance: Money}>
     */
    public function weeklyBalances(MoneyAccount $account, int $weeks = 6): array
    {
        $current = $this->balanceOf($account)->balance;
        $from = $this->asOf->subWeeks($weeks - 1)->toDateString();

        $movements = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.ledger_account_id', $account->ledger_account_id)
            ->whereDate('journal_entries.posted_on', '>', $from)
            ->whereDate('journal_entries.posted_on', '<=', $this->asOf->toDateString())
            ->get(['journal_entries.posted_on', 'journal_lines.side', 'journal_lines.amount_minor']);

        $points = [];

        for ($week = $weeks - 1; $week >= 0; $week--) {
            $endsOn = $this->asOf->subWeeks($week);
            $after = $movements
                ->filter(fn ($line): bool => CarbonImmutable::parse($line->posted_on)->toDateString() > $endsOn->toDateString())
                ->sum(fn ($line): int => $line->side->value === 'debit' ? $line->amount_minor : -$line->amount_minor);

            $points[] = ['ends_on' => $endsOn, 'balance' => $current->minus(Money::ofMinor($after, $account->currency))];
        }

        return $points;
    }
}
