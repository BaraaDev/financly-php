<?php

namespace App\Http\Resources;

use App\Models\Debt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Debt
 */
class DebtResource extends JsonResource
{
    /**
     * Transform the resource into an array (specs/007 contracts/api-v1.md).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $next = $this->nextInstallment();

        return [
            'id' => $this->ulid,
            'direction' => $this->direction->value,
            'title' => $this->title,
            'party' => ['id' => $this->party->ulid, 'name' => $this->party->name],
            'principal' => MoneyJson::of($this->principal),
            'interest_total' => MoneyJson::of($this->interestTotal()),
            'paid' => MoneyJson::of($this->paid()),
            'remaining' => MoneyJson::of($this->remaining()),
            'remaining_principal' => MoneyJson::of($this->remainingPrincipal()),
            'status' => $this->status()->value,
            'days_overdue' => $this->daysOverdue(),
            'next_installment' => $next ? ['due_on' => $next->due_on->toDateString(), 'amount' => MoneyJson::of($next->remaining($this->currency))] : null,
            'interest' => [
                'model' => $this->interest_model->value,
                'method' => $this->interest_method?->value,
                'rate_period' => $this->rate_period?->value,
                'rate' => $this->interest_rate !== null ? (string) $this->interest_rate : null,
            ],
            'origin' => $this->origin->value,
            'money_account' => $this->moneyAccount ? ['id' => $this->moneyAccount->ulid, 'name' => $this->moneyAccount->name] : null,
            'started_on' => $this->started_on->toDateString(),
            'due_on' => $this->due_on?->toDateString(),
            'reason' => $this->reason,
            'repayment_method' => $this->repayment_method,
            'notes' => $this->notes,
            'closed_reason' => $this->closed_reason,
            'next_follow_up_on' => $this->whenLoaded('followUps', fn () => $this->nextFollowUpOn()?->toDateString()),
            'installments' => DebtInstallmentResource::collection($this->whenLoaded('installments')),
            'payments' => DebtPaymentResource::collection($this->whenLoaded('payments')),
            'follow_ups' => DebtFollowUpResource::collection($this->whenLoaded('followUps')),
            'can' => [
                'pay' => $user?->can('pay', $this->resource) ?? false,
                'write_off' => $user?->can('writeOff', $this->resource) ?? false,
                'delete' => $user?->can('delete', $this->resource) ?? false,
            ],
        ];
    }
}
