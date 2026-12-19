<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The debts totals of App\Support\Finance\DebtSummary::for(), in the base currency.
 *
 * @property array<string, mixed> $resource
 */
class DebtSummaryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $summary = $this->resource;

        return [
            'owed_to_me' => MoneyJson::of($summary['owed_to_me']),
            'owed_to_me_parties' => $summary['owed_to_me_parties'],
            'i_owe' => MoneyJson::of($summary['i_owe']),
            'i_owe_debts' => $summary['i_owe_debts'],
            'net' => MoneyJson::of($summary['net']),
            'overdue' => MoneyJson::of($summary['overdue']),
            'overdue_installments' => $summary['overdue_installments'],
            'due_30_days' => [
                'owed_to_me' => MoneyJson::of($summary['due_soon_owed_to_me']),
                'i_owe' => MoneyJson::of($summary['due_soon_i_owe']),
            ],
            'missing_rates' => $summary['missing_rates'],
        ];
    }
}
