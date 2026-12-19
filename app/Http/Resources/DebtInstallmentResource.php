<?php

namespace App\Http\Resources;

use App\Models\DebtInstallment;
use Brick\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DebtInstallment
 */
class DebtInstallmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $currency = $this->debt->currency;

        return [
            'sequence' => $this->sequence,
            'due_on' => $this->due_on->toDateString(),
            'principal' => MoneyJson::of(Money::ofMinor($this->principal_minor, $currency)),
            'interest' => MoneyJson::of(Money::ofMinor($this->interest_minor, $currency)),
            'paid' => MoneyJson::of(Money::ofMinor($this->paidMinor(), $currency)),
            'remaining' => MoneyJson::of($this->remaining($currency)),
            'status' => $this->status()->value,
        ];
    }
}
