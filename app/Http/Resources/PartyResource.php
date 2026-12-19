<?php

namespace App\Http\Resources;

use App\Enums\PartyRole;
use App\Models\Party;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Party
 */
class PartyResource extends JsonResource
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
            'kind' => $this->kind->value,
            'name' => $this->name,
            'roles' => $this->roles->map(fn (PartyRole $role): string => $role->value)->values()->all(),
            'phone' => $this->phone,
            'email' => $this->email,
            'archived' => $this->isArchived(),
        ];
    }
}
