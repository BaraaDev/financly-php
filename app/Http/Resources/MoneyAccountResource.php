<?php

namespace App\Http\Resources;

use App\Support\Finance\AccountBalance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A money account with its ledger balance. Built from AccountBalances so balances are read once per request, not per row.
 *
 * @mixin AccountBalance
 */
class MoneyAccountResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $account = $this->account;

        return [
            'id' => $account->ulid,
            'kind' => $account->kind->value,
            'name' => $account->name,
            'institution' => $account->institution,
            'currency' => $account->currency,
            'balance' => MoneyJson::of($this->balance),
            'base_value' => MoneyJson::of($this->currentBaseValue),
            'rate' => $this->rate === null ? null : [
                'value' => (string) $this->rate->rate,
                'effective_on' => $this->rate->effectiveOn->toDateString(),
            ],
            'rate_missing' => $this->rateMissing(),
            'unrealized_difference' => MoneyJson::of($this->unrealizedDifference()),
            'low_balance' => MoneyJson::of($account->low_balance),
            'is_below_low_balance' => $this->isBelowLowBalance(),
            'credit_limit' => MoneyJson::of($account->credit_limit),
            'payment_day' => $account->payment_day,
            'last_activity_on' => $this->lastActivityOn?->toDateString(),
            'archived' => $account->isArchived(),
        ];
    }
}
