<?php

namespace App\Http\Resources;

use App\Models\Workspace;
use App\Support\WorkspaceRoles;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Workspace
 */
class WorkspaceResource extends JsonResource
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
            'type' => $this->type->value,
            'name' => $this->name,
            'base_currency' => $this->base_currency,
            'color' => $this->color(),
            'archived' => $this->isArchived(),
            'role' => $user->activeMembershipIn($this->resource)?->role,
            'member_count' => $this->activeMemberships()->count(),
            'permissions' => array_values(array_filter(
                WorkspaceRoles::permissionNames(),
                fn (string $permission): bool => $user->can($permission),
            )),
        ];
    }
}
