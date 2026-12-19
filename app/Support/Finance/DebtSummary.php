<?php

namespace App\Support\Finance;

use App\Enums\DebtDirection;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\Party;
use App\Models\Workspace;
use App\Support\Money\ExchangeRates;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Debt totals computed in SQL over the current schedules, in the workspace's base currency at today's rates (FR-012, FR-014, SC-006).
 * Owed to me and I owe are principal, so they equal the ledger; overdue and due amounts are whole installments, interest included.
 * Written-off debts are left out of every total.
 */
class DebtSummary
{
    public const REMAINING_SQL = '(debt_installments.principal_minor + debt_installments.interest_minor - debt_installments.paid_principal_minor - debt_installments.paid_interest_minor - debt_installments.forgiven_minor - debt_installments.forgiven_interest_minor)';

    /**
     * Principal still owed: what receivables and payables hold. Interest is income or expense only when paid (research R1).
     */
    public const REMAINING_PRINCIPAL_SQL = '(debt_installments.principal_minor - debt_installments.paid_principal_minor - debt_installments.forgiven_minor)';

    public const DUE_SOON_WINDOW_DAYS = 30;

    /**
     * Add remaining_minor (principal still owed) and next_due_on to every debt row of the query, without loading installments.
     *
     * @param  Builder<Debt>  $query
     * @return Builder<Debt>
     */
    public static function withFigures(Builder $query): Builder
    {
        $remaining = self::REMAINING_SQL;
        $principal = self::REMAINING_PRINCIPAL_SQL;

        return $query
            ->addSelect([
                'remaining_minor' => DB::table('debt_installments')
                    ->selectRaw("coalesce(sum({$principal}), 0)")
                    ->whereColumn('debt_installments.debt_id', 'debts.id')
                    ->whereNull('debt_installments.rescheduled_at'),
                'next_due_on' => DB::table('debt_installments')
                    ->selectRaw('min(debt_installments.due_on)')
                    ->whereColumn('debt_installments.debt_id', 'debts.id')
                    ->whereNull('debt_installments.rescheduled_at')
                    ->whereRaw("{$remaining} > 0"),
            ]);
    }

    /**
     * Debts with at least one installment unpaid after its due date.
     *
     * @param  Builder<Debt>  $query
     */
    public static function whereOverdue(Builder $query, CarbonImmutable $today): void
    {
        $query->whereNull('debts.closed_reason')->whereExists(fn ($installments) => $installments
            ->selectRaw('1')
            ->from('debt_installments')
            ->whereColumn('debt_installments.debt_id', 'debts.id')
            ->whereNull('debt_installments.rescheduled_at')
            ->whereDate('debt_installments.due_on', '<', $today->toDateString())
            ->whereRaw(self::REMAINING_SQL.' > 0'));
    }

    /**
     * Debts with nothing left, settled ones included.
     *
     * @param  Builder<Debt>  $query
     */
    public static function wherePaid(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('debts.closed_reason', 'settled')
            ->orWhere(fn (Builder $open) => $open->whereNull('debts.closed_reason')->whereNotExists(fn ($installments) => $installments
                ->selectRaw('1')
                ->from('debt_installments')
                ->whereColumn('debt_installments.debt_id', 'debts.id')
                ->whereNull('debt_installments.rescheduled_at')
                ->whereRaw(self::REMAINING_SQL.' > 0'))));
    }

    /**
     * @return array{
     *     currency: string,
     *     owed_to_me: Money, owed_to_me_parties: int,
     *     i_owe: Money, i_owe_debts: int,
     *     net: Money,
     *     overdue: Money, overdue_installments: int, overdue_parties: list<string>,
     *     due_soon_owed_to_me: Money, due_soon_i_owe: Money,
     *     missing_rates: list<string>
     * }
     */
    public static function for(Workspace $workspace, ?string $partyUlid = null, ?string $currency = null): array
    {
        $today = Clock::today();
        $base = $workspace->base_currency;
        $remaining = self::REMAINING_SQL;

        $rows = DB::table('debt_installments')
            ->join('debts', 'debts.id', '=', 'debt_installments.debt_id')
            ->where('debts.workspace_id', $workspace->id)
            ->whereNull('debts.deleted_at')
            ->whereNull('debts.closed_reason')
            ->whereNull('debt_installments.rescheduled_at')
            ->whereRaw("{$remaining} > 0")
            ->when($partyUlid, fn ($query) => $query->where('debts.party_id', Party::query()->where('ulid', $partyUlid)->value('id')))
            ->when($currency, fn ($query) => $query->where('debts.currency', $currency))
            ->groupBy('debts.direction', 'debts.currency')
            ->selectRaw('debts.direction as direction, debts.currency as currency')
            ->selectRaw('sum('.self::REMAINING_PRINCIPAL_SQL.') as remaining')
            ->selectRaw("sum(case when debt_installments.due_on < ? then {$remaining} else 0 end) as overdue", [$today->toDateString()])
            ->selectRaw('sum(case when debt_installments.due_on < ? then 1 else 0 end) as overdue_count', [$today->toDateString()])
            ->selectRaw("sum(case when debt_installments.due_on >= ? and debt_installments.due_on <= ? then {$remaining} else 0 end) as due_soon", [$today->toDateString(), $today->addDays(self::DUE_SOON_WINDOW_DAYS)->toDateString()])
            ->get();

        $rates = app(ExchangeRates::class);
        $zero = Money::zero($base);
        $totals = ['owed_to_me' => $zero, 'i_owe' => $zero, 'overdue' => $zero, 'due_soon_owed_to_me' => $zero, 'due_soon_i_owe' => $zero];
        $overdueInstallments = 0;
        $missing = [];

        foreach ($rows as $row) {
            $rate = $rates->latestOnOrBefore($workspace, $row->currency, $base, $today)?->rate;

            if ($rate === null) {
                $missing[] = $row->currency;

                continue;
            }

            $toBase = fn (int|string $minor): Money => Money::of(Money::ofMinor((string) $minor, $row->currency)->getAmount()->multipliedBy($rate), $base, roundingMode: RoundingMode::HalfEven);
            $direction = $row->direction === DebtDirection::OwedToMe->value ? 'owed_to_me' : 'i_owe';

            $totals[$direction] = $totals[$direction]->plus($toBase($row->remaining));
            $totals['overdue'] = $totals['overdue']->plus($toBase($row->overdue));
            $totals['due_soon_'.$direction] = $totals['due_soon_'.$direction]->plus($toBase($row->due_soon));
            $overdueInstallments += (int) $row->overdue_count;
        }

        $open = Debt::query()
            ->where('debts.workspace_id', $workspace->id)
            ->whereNull('debts.closed_reason')
            ->when($partyUlid, fn ($query) => $query->whereRelation('party', 'ulid', $partyUlid))
            ->when($currency, fn ($query) => $query->where('debts.currency', $currency));

        $unpaid = fn (Builder $query) => $query->whereExists(fn ($installments) => $installments
            ->selectRaw('1')
            ->from('debt_installments')
            ->whereColumn('debt_installments.debt_id', 'debts.id')
            ->whereNull('debt_installments.rescheduled_at')
            ->whereRaw("{$remaining} > 0"));

        $overdueParties = (clone $open)->tap(fn (Builder $query) => self::whereOverdue($query, $today))
            ->join('parties', 'parties.id', '=', 'debts.party_id')
            ->distinct()
            ->orderBy('parties.name')
            ->pluck('parties.name')
            ->all();

        return [
            'currency' => $base,
            'owed_to_me' => $totals['owed_to_me'],
            'owed_to_me_parties' => (clone $open)->tap($unpaid)->where('direction', DebtDirection::OwedToMe)->distinct()->count('party_id'),
            'i_owe' => $totals['i_owe'],
            'i_owe_debts' => (clone $open)->tap($unpaid)->where('direction', DebtDirection::IOwe)->count(),
            'net' => $totals['owed_to_me']->minus($totals['i_owe']),
            'overdue' => $totals['overdue'],
            'overdue_installments' => $overdueInstallments,
            'overdue_parties' => $overdueParties,
            'due_soon_owed_to_me' => $totals['due_soon_owed_to_me'],
            'due_soon_i_owe' => $totals['due_soon_i_owe'],
            'missing_rates' => array_values(array_unique($missing)),
        ];
    }

    /**
     * Counts for the filter chips: all, owed to me, I owe, overdue, paid, written off.
     *
     * @param  Builder<Debt>  $scope
     * @return array{all: int, owed_to_me: int, i_owe: int, overdue: int, paid: int, written_off: int}
     */
    public static function counts(Builder $scope): array
    {
        $today = Clock::today();
        $overdue = (clone $scope)->tap(fn (Builder $query) => self::whereOverdue($query, $today))->toBase()->select('debts.id');
        $paid = (clone $scope)->tap(fn (Builder $query) => self::wherePaid($query))->toBase()->select('debts.id');

        // One query instead of six: each chip counts the debts of the scope that match its condition.
        $row = (clone $scope)->toBase()
            ->selectRaw('count(*) as all_debts')
            ->selectRaw('sum(case when debts.direction = ? then 1 else 0 end) as owed_to_me', [DebtDirection::OwedToMe->value])
            ->selectRaw('sum(case when debts.direction = ? then 1 else 0 end) as i_owe', [DebtDirection::IOwe->value])
            ->selectRaw('sum(case when debts.id in ('.$overdue->toSql().') then 1 else 0 end) as overdue', $overdue->getBindings())
            ->selectRaw('sum(case when debts.id in ('.$paid->toSql().') then 1 else 0 end) as paid', $paid->getBindings())
            ->selectRaw("sum(case when debts.closed_reason = 'written_off' then 1 else 0 end) as written_off")
            ->first();

        return [
            'all' => (int) $row->all_debts,
            'owed_to_me' => (int) $row->owed_to_me,
            'i_owe' => (int) $row->i_owe,
            'overdue' => (int) $row->overdue,
            'paid' => (int) $row->paid,
            'written_off' => (int) $row->written_off,
        ];
    }

    /**
     * Unpaid installments falling due in the next 30 days, soonest first (dashboard card, FR-015).
     *
     * @return Collection<int, DebtInstallment>
     */
    public static function upcoming(Workspace $workspace, int $limit = 3): Collection
    {
        $today = Clock::today();

        return DebtInstallment::query()
            ->select('debt_installments.*')
            ->join('debts', 'debts.id', '=', 'debt_installments.debt_id')
            ->where('debts.workspace_id', $workspace->id)
            ->whereNull('debts.deleted_at')
            ->whereNull('debts.closed_reason')
            ->whereNull('debt_installments.rescheduled_at')
            ->whereRaw(self::REMAINING_SQL.' > 0')
            ->whereBetween('debt_installments.due_on', [$today->toDateString(), $today->addDays(self::DUE_SOON_WINDOW_DAYS)->toDateString()])
            ->orderBy('debt_installments.due_on')
            ->orderBy('debt_installments.id')
            ->limit($limit)
            ->with(['debt.party'])
            ->get();
    }

    /**
     * The debt late the longest, with how much of it is overdue.
     *
     * @return array{debt: Debt, amount: Money, days: int}|null
     */
    public static function mostOverdue(Workspace $workspace): ?array
    {
        $today = Clock::today();
        $oldest = DebtInstallment::query()
            ->select('debt_installments.*')
            ->join('debts', 'debts.id', '=', 'debt_installments.debt_id')
            ->where('debts.workspace_id', $workspace->id)
            ->whereNull('debts.deleted_at')
            ->whereNull('debts.closed_reason')
            ->whereNull('debt_installments.rescheduled_at')
            ->whereRaw(self::REMAINING_SQL.' > 0')
            ->whereDate('debt_installments.due_on', '<', $today->toDateString())
            ->orderBy('debt_installments.due_on')
            ->first();

        if ($oldest === null) {
            return null;
        }

        $debt = Debt::query()->with(['party', 'installments'])->findOrFail($oldest->debt_id);
        $overdue = $debt->installments->filter(fn (DebtInstallment $installment): bool => $installment->isOverdue($today))->sum(fn (DebtInstallment $installment): int => $installment->remainingMinor());

        return ['debt' => $debt, 'amount' => Money::ofMinor($overdue, $debt->currency), 'days' => Clock::daysBetween($oldest->due_on, $today)];
    }
}
