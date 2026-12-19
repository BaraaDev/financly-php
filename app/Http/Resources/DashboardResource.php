<?php

namespace App\Http\Resources;

use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\Workspace;
use App\Support\Finance\AccountBalance;
use App\Support\Finance\DashboardFigures;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The dashboard figures from App\Support\Finance\DashboardFigures, without the blocks the member may not view.
 *
 * @property array<string, mixed> $resource
 */
class DashboardResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $figures = $this->resource;
        $user = $request->user();
        $canAccounts = $user->can('accounts.view');
        $canTransactions = $user->can('transactions.view');
        $ids = fn ($balances): array => $balances->map(fn (AccountBalance $balance): string => $balance->account->ulid)->values()->all();

        return [
            'month' => $figures['month']->format('Y-m'),
            'base_currency' => $figures['base_currency'],
            'net_worth' => $this->when($canAccounts, fn (): array => [
                'value' => MoneyJson::of($figures['net_worth']['value']),
                'change_this_month' => MoneyJson::of($figures['net_worth']['change_this_month']),
                'excludes_missing_rate' => $ids($figures['net_worth']['excludes_missing_rate']),
            ]),
            'available' => $this->when($canAccounts, fn (): array => [
                'value' => MoneyJson::of($figures['available']['value']),
                'accounts' => $figures['available']['accounts'],
                'currencies' => $figures['available']['currencies'],
                'excludes_missing_rate' => $ids($figures['available']['excluded']),
            ]),
            'income' => $this->when($canTransactions, fn (): array => [
                'value' => MoneyJson::of($figures['income']['value']),
                'previous' => MoneyJson::of($figures['income']['previous']),
                'change_percent' => $figures['income']['change_percent'],
            ]),
            'expenses' => $this->when($canTransactions, fn (): array => [
                'value' => MoneyJson::of($figures['expenses']['value']),
                'previous' => MoneyJson::of($figures['expenses']['previous']),
                'change_percent' => $figures['expenses']['change_percent'],
            ]),
            'chart' => $this->when($canTransactions, fn (): array => array_map(fn (array $point): array => [
                'month' => $point['month']->format('Y-m'),
                'income' => MoneyJson::of($point['income']),
                'expenses' => MoneyJson::of($point['expenses']),
            ], $figures['chart'])),
            'month_net' => $this->when($canTransactions, fn (): ?array => MoneyJson::of($figures['month_net'])),
            'savings_rate_percent' => $this->when($canTransactions, $figures['savings_rate_percent']),
            'average_expenses_6m' => $this->when($canTransactions, fn (): ?array => MoneyJson::of($figures['average_expenses_6m'])),
            'top_categories' => $this->when($canTransactions, fn (): array => array_map(fn (array $row): array => [
                'category' => CategoryResource::make($row['category'])->resolve($request),
                'value' => MoneyJson::of($row['value']),
            ], $figures['top_categories'])),
            'accounts' => $this->when($canAccounts, fn () => MoneyAccountResource::collection($figures['accounts'])),
            'latest_transactions' => $this->when($canTransactions, fn () => TransactionResource::collection($figures['latest_transactions']->take(5)->load(['category.parent', 'party', 'recurringRule', 'attachments', 'creator']))),
            'waiting_occurrences' => $this->when($canTransactions, fn (): array => $this->waitingOccurrences($request->route('workspace'), $figures['base_currency'])),
            'coming_soon' => $figures['coming_soon'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function waitingOccurrences(Workspace $workspace, string $baseCurrency): array
    {
        $occurrences = DashboardFigures::waitingOccurrences($workspace);
        $currencies = $occurrences->isEmpty() ? collect() : MoneyAccount::query()
            ->whereIn('ulid', $occurrences->map(fn (RecurringOccurrence $occurrence): ?string => $occurrence->rule->template['money_account'] ?? null)->filter()->unique()->values())
            ->pluck('currency', 'ulid');

        return $occurrences->map(fn (RecurringOccurrence $occurrence): array => [
            'id' => $occurrence->id,
            'rule' => $occurrence->rule->ulid,
            'due_on' => $occurrence->due_on->toDateString(),
            'kind' => $occurrence->rule->template['kind'],
            'description' => $occurrence->rule->template['description'],
            'amount' => MoneyJson::of(Money::of(
                $occurrence->rule->template['amount'],
                $currencies->get($occurrence->rule->template['money_account']) ?? $baseCurrency,
            )),
        ])->values()->all();
    }
}
