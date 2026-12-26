<?php

namespace App\Http\Resources;

use App\Models\DebtPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DebtPayment
 */
class DebtPaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'client_request_id' => $this->client_request_id,
            'kind' => $this->kind->value,
            'paid_on' => $this->paid_on->toDateString(),
            'amount' => MoneyJson::of($this->amount),
            'money_account' => $this->moneyAccount ? ['id' => $this->moneyAccount->ulid, 'name' => $this->moneyAccount->name] : null,
            'note' => $this->note,
        ];
    }
}
