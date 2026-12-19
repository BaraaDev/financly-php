<?php

namespace App\Livewire\Forms;

use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Models\Category;
use Livewire\Form;

class CategoryForm extends Form
{
    public string $kind = 'expense';

    public ?string $parent = null;

    public string $name_ar = '';

    public string $name_en = '';

    public string $icon = 'dots';

    public ?string $cost_behavior = 'variable';

    public ?int $editingId = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $editing = $this->editingId ? Category::query()->find($this->editingId) : null;

        return StoreCategoryRequest::rulesFor($this->all(), $editing);
    }

    public function fillFrom(Category $category): void
    {
        $this->editingId = $category->id;
        $this->kind = $category->kind->value;
        $this->parent = $category->parent?->ulid;
        $this->name_ar = $category->name_ar;
        $this->name_en = $category->name_en;
        $this->icon = $category->icon;
        $this->cost_behavior = $category->cost_behavior?->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->only(['kind', 'parent', 'name_ar', 'name_en', 'icon', 'cost_behavior']);
    }
}
