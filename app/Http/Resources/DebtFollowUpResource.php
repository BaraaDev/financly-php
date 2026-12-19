<?php

namespace App\Http\Resources;

use App\Models\DebtFollowUp;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DebtFollowUp
 */
class DebtFollowUpResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'channel' => $this->channel->value,
            'note' => $this->note,
            'next_follow_up_on' => $this->next_follow_up_on?->toDateString(),
            'created_at' => $this->created_at->toIso8601String(),
            'created_by' => $this->creator?->name,
        ];
    }
}
