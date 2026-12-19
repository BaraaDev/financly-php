<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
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
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'appearance' => $this->appearance?->value,
            'two_factor_enabled' => $this->hasTwoFactorEnabled(),
            'default_workspace' => $this->defaultWorkspace?->ulid,
            'workspaces' => WorkspaceSummaryResource::collection($this->whenLoaded('workspaces')),
        ];
    }
}
