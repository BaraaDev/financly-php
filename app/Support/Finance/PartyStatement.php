<?php

namespace App\Support\Finance;

use App\Enums\Side;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\Party;
use App\Models\Workspace;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * A party's debt movements read from the ledger, one table per currency, with opening, running and closing balances (FR-018, research R9).
 * A positive balance is owed to me, a negative one is owed by me.
 */
class PartyStatement
{
    /**
     * @return list<array{
     *     currency: string,
     *     opening: Money,
     *     rows: list<array{date: CarbonImmutable, number: string, debt: ?Debt, description: string, debit: ?Money, credit: ?Money, balance: Money}>,
     *     closing: Money
     * }>
     */
    public static function for(Workspace $workspace, Party $party, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null, ?Debt $debt = null): array
    {
        $lines = self::lines($workspace, $party, $debt)
            ->when($to, fn (Builder $query) => $query->whereDate('journal_entries.posted_on', '<=', $to->toDateString()))
            ->orderBy('journal_entries.posted_on')
            ->orderBy('journal_entries.number')
            ->orderBy('journal_lines.id')
            ->get();

        $debts = self::debtsOf($lines);
        $statements = [];

        foreach ($lines->groupBy('currency') as $currency => $currencyLines) {
            $balance = Money::zero($currency);
            $opening = Money::zero($currency);
            $rows = [];

            foreach ($currencyLines as $line) {
                $amount = Money::ofMinor($line->amount_minor, $currency);
                $signed = $line->side === Side::Debit ? $amount : $amount->negated();
                $postedOn = CarbonImmutable::parse($line->posted_on);
                $balance = $balance->plus($signed);

                if ($from !== null && $postedOn->lt($from)) {
                    $opening = $balance;

                    continue;
                }

                $rows[] = [
                    'date' => $postedOn,
                    'number' => (string) $line->entry_number,
                    'debt' => $debts[$line->source_type.':'.$line->source_id] ?? null,
                    'description' => (string) $line->description,
                    'debit' => $line->side === Side::Debit ? $amount : null,
                    'credit' => $line->side === Side::Credit ? $amount : null,
                    'balance' => $balance,
                ];
            }

            $statements[] = ['currency' => $currency, 'opening' => $opening, 'rows' => $rows, 'closing' => $balance];
        }

        return $statements;
    }

    /**
     * @return Builder<JournalLine>
     */
    private static function lines(Workspace $workspace, Party $party, ?Debt $debt): Builder
    {
        $accounts = LedgerAccount::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->whereIn('system_key', ['receivables', 'payables'])
            ->pluck('id');

        $debtIds = $debt !== null
            ? collect([$debt->id])
            : Debt::query()->withoutGlobalScope('workspace')->withTrashed()->where('workspace_id', $workspace->id)->where('party_id', $party->id)->pluck('id');
        $paymentIds = DebtPayment::query()->withoutGlobalScope('workspace')->withTrashed()->whereIn('debt_id', $debtIds)->pluck('id');

        return JournalLine::query()
            ->withoutGlobalScope('workspace')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.workspace_id', $workspace->id)
            ->where('journal_lines.party_id', $party->id)
            ->whereIn('journal_lines.ledger_account_id', $accounts)
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query->where('journal_entries.source_type', (new Debt)->getMorphClass())->whereIn('journal_entries.source_id', $debtIds))
                ->orWhere(fn (Builder $query) => $query->where('journal_entries.source_type', (new DebtPayment)->getMorphClass())->whereIn('journal_entries.source_id', $paymentIds)))
            ->select([
                'journal_lines.id', 'journal_lines.side', 'journal_lines.amount_minor', 'journal_lines.currency',
                'journal_entries.posted_on', 'journal_entries.number as entry_number', 'journal_entries.description',
                'journal_entries.source_type', 'journal_entries.source_id',
            ]);
    }

    /**
     * The debt behind each entry source, keyed "type:id".
     *
     * @param  Collection<int, JournalLine>  $lines
     * @return array<string, Debt>
     */
    private static function debtsOf(Collection $lines): array
    {
        $debtMorph = (new Debt)->getMorphClass();
        $paymentMorph = (new DebtPayment)->getMorphClass();
        $map = [];

        $debts = Debt::query()->withoutGlobalScope('workspace')->withTrashed()
            ->whereIn('id', $lines->where('source_type', $debtMorph)->pluck('source_id'))
            ->get()->keyBy('id');

        foreach ($debts as $id => $debt) {
            $map[$debtMorph.':'.$id] = $debt;
        }

        $payments = DebtPayment::query()->withoutGlobalScope('workspace')->withTrashed()
            ->with(['debt' => fn ($query) => $query->withoutGlobalScope('workspace')->withTrashed()])
            ->whereIn('id', $lines->where('source_type', $paymentMorph)->pluck('source_id'))
            ->get();

        foreach ($payments as $payment) {
            $map[$paymentMorph.':'.$payment->id] = $payment->debt;
        }

        return $map;
    }
}
