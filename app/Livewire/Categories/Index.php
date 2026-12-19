<?php

namespace App\Livewire\Categories;

use App\Actions\Categories\ArchiveCategory;
use App\Actions\Categories\CreateCategory;
use App\Actions\Categories\DeleteCategory;
use App\Actions\Categories\RenameCategory;
use App\Actions\Categories\RestoreCategory;
use App\Enums\CategoryKind;
use App\Exceptions\HasHistory;
use App\Livewire\Forms\CategoryForm;
use App\Models\Category;
use App\Models\Workspace;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Main and sub-categories of income and spending (US6). Uses the list and dialog patterns of artboards 14 and 38.
 */
class Index extends Component
{
    public Workspace $workspace;

    #[Url]
    public string $kind = 'expense';

    #[Url]
    public bool $archived = false;

    public CategoryForm $form;

    public ?string $archiving = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Category::class);
    }

    public function create(?string $parent = null): void
    {
        $this->authorize('create', Category::class);

        $this->form->reset();
        $this->form->kind = $this->kind;
        $this->form->parent = $parent;
        $this->form->cost_behavior = $this->kind === CategoryKind::Expense->value ? 'variable' : null;
        $this->resetErrorBag();
        $this->dispatch('open-dialog', 'category');
    }

    public function edit(string $ulid): void
    {
        $category = $this->find($ulid);
        $this->authorize('update', $category);

        $this->form->fillFrom($category);
        $this->resetErrorBag();
        $this->dispatch('open-dialog', 'category');
    }

    public function save(CreateCategory $createCategory, RenameCategory $renameCategory): void
    {
        $category = $this->form->editingId ? Category::query()->findOrFail($this->form->editingId) : null;
        $this->authorize($category ? 'update' : 'create', $category ?? Category::class);

        $this->form->validate();

        $category !== null
            ? $renameCategory->handle($category, $this->form->payload())
            : $createCategory->handle($this->workspace, $this->form->payload());

        $this->form->reset();
        unset($this->categories);
        $this->dispatch('close-dialog');
        $this->dispatch('toast', message: __('categories.saved'));
    }

    public function confirmArchive(string $ulid): void
    {
        $this->authorize('archive', $this->find($ulid));

        $this->archiving = $ulid;
        $this->dispatch('open-dialog', 'archive-category');
    }

    public function archive(ArchiveCategory $archiveCategory): void
    {
        $category = $this->find((string) $this->archiving);
        $this->authorize('archive', $category);

        $archiveCategory->handle($category);

        $this->archiving = null;
        unset($this->categories);
        $this->dispatch('close-dialog');
        $this->dispatch('toast', message: __('categories.archived_toast'));
    }

    public function restore(string $ulid, RestoreCategory $restoreCategory): void
    {
        $category = $this->find($ulid);
        $this->authorize('archive', $category);

        $restoreCategory->handle($category);

        unset($this->categories);
        $this->dispatch('toast', message: __('categories.restored_toast'));
    }

    public function delete(string $ulid, DeleteCategory $deleteCategory): void
    {
        $category = $this->find($ulid);
        $this->authorize('archive', $category);

        try {
            $deleteCategory->handle($category);
        } catch (HasHistory $exception) {
            $this->addError('category', $exception->getMessage());
            $this->confirmArchive($ulid);

            return;
        }

        unset($this->categories);
        $this->dispatch('toast', message: __('categories.deleted_toast'));
    }

    /**
     * Main categories of the selected kind, each with its sub-categories.
     *
     * @return Collection<int, Category>
     */
    #[Computed]
    public function categories(): Collection
    {
        $all = Category::query()
            ->ofKind(CategoryKind::from($this->kind))
            ->when($this->archived, fn ($query) => $query->archived(), fn ($query) => $query->active())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $mains = $this->archived ? $all : $all->whereNull('parent_id');

        return $mains->each(fn (Category $main) => $main->setRelation('children', $this->archived ? collect() : $all->where('parent_id', $main->id)->values()))->values();
    }

    /**
     * @return Collection<int, Category>
     */
    #[Computed]
    public function parents(): Collection
    {
        return Category::query()->ofKind(CategoryKind::from($this->form->kind))->active()->whereNull('parent_id')->orderBy('sort_order')->get();
    }

    private function find(string $ulid): Category
    {
        return Category::query()->where('ulid', $ulid)->firstOrFail();
    }

    public function render(): View
    {
        return view('livewire.categories.index')->title(__('categories.title'));
    }
}
