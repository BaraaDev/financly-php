<?php

namespace App\Http\Resources;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Category
 */
class CategoryResource extends JsonResource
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
            'name' => $this->name(),
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'icon' => $this->icon,
            'cost_behavior' => $this->cost_behavior?->value,
            'parent' => $this->parent_id ? $this->whenLoaded('parent', fn () => $this->parent->ulid, fn () => Category::query()->whereKey($this->parent_id)->value('ulid')) : null,
            'archived' => $this->isArchived(),
        ];
    }
}
