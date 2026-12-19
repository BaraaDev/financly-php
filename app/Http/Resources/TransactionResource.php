<?php

namespace App\Http\Resources;

use App\Models\JournalEntry;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Transaction
 */
class TransactionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->ulid,
            'kind' => $this->kind->value,
            'occurred_on' => $this->occurred_on->toDateString(),
            'scheduled' => $this->isScheduled(),
            'amount' => MoneyJson::of($this->amount),
            'base_amount' => MoneyJson::of($this->base_amount),
            'rate' => (string) $this->rate,
            'money_account' => ['id' => $this->moneyAccount->ulid, 'name' => $this->moneyAccount->name],
            'to_money_account' => $this->toMoneyAccount ? ['id' => $this->toMoneyAccount->ulid, 'name' => $this->toMoneyAccount->name] : null,
            'to_amount' => MoneyJson::of($this->to_amount),
            'implied_rate' => $this->impliedRate() !== null ? (string) $this->impliedRate() : null,
            'category' => $this->category ? ['id' => $this->category->ulid, 'name' => $this->category->name(), 'parent' => $this->category->parent?->ulid] : null,
            'party' => $this->party ? ['id' => $this->party->ulid, 'name' => $this->party->name] : null,
            'description' => $this->description,
            'note' => $this->note,
            'recurring' => $this->recurringRule ? [
                'id' => $this->recurringRule->ulid,
                'frequency' => $this->recurringRule->frequency->value,
                'interval' => $this->recurringRule->interval,
            ] : null,
            'attachments' => AttachmentResource::collection($this->attachments),
            'version' => $this->version,
            'created_by' => $this->creator ? ['id' => $this->creator->id, 'name' => $this->creator->name] : null,
            'can' => [
                'update' => (bool) $user?->can('update', $this->resource),
                'delete' => (bool) $user?->can('delete', $this->resource),
            ],
            'history' => $this->whenLoaded('entries', fn () => $this->entries->map(fn (JournalEntry $entry): array => [
                'entry' => $entry->displayNumber(),
                'kind' => $entry->kind->value,
                'posted_on' => $entry->posted_on->toDateString(),
                'reverses' => $entry->reverses?->displayNumber(),
            ])->values()->all()),
        ];
    }
}
