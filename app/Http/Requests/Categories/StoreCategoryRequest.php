<?php

namespace App\Http\Requests\Categories;

use App\Enums\CategoryKind;
use App\Enums\CostBehavior;
use App\Models\Category;
use App\Support\CurrentWorkspace;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Category::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::rulesFor($this->all());
    }

    /**
     * Shared with App\Livewire\Forms\CategoryForm.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, array<mixed>>
     */
    public static function rulesFor(array $input, ?Category $editing = null): array
    {
        $workspaceId = app(CurrentWorkspace::class)->workspace()?->id;
        $kind = $editing?->kind->value ?? (string) ($input['kind'] ?? '');
        $parentId = $editing?->parent_id ?? (filled($input['parent'] ?? null) ? Category::query()->where('ulid', $input['parent'])->value('id') : null);

        $unique = fn (string $column) => Rule::unique('categories', $column)
            ->where('workspace_id', $workspaceId)
            ->where(fn ($query) => $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId))
            ->ignore($editing?->id);

        $rules = [
            'name_ar' => ['required', 'string', 'max:80', $unique('name_ar')],
            'name_en' => ['required', 'string', 'max:80', $unique('name_en')],
            'icon' => ['nullable', Rule::in(array_keys(Category::ICONS))],
            'cost_behavior' => $kind === CategoryKind::Expense->value ? ['nullable', Rule::enum(CostBehavior::class)] : ['nullable'],
        ];

        if ($editing === null) {
            $rules['kind'] = ['required', Rule::enum(CategoryKind::class)];
            $rules['parent'] = ['nullable', 'string', Rule::exists('categories', 'ulid')
                ->where('workspace_id', $workspaceId)
                ->whereNull('parent_id')
                ->whereNull('archived_at')
                ->where('kind', $kind)];
        }

        return $rules;
    }
}
