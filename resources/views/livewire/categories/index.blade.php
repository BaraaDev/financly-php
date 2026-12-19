<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('categories.title') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ __('categories.subtitle') }}</span>
        </div>
        @can('create', \App\Models\Category::class)
            <x-button wire:click="create">+ {{ __('categories.add') }}</x-button>
        @endcan
    </div>

    @error('category')
        <x-alert tone="warning">{{ $message }}</x-alert>
    @enderror

    <div class="flex flex-wrap items-center gap-2">
        @foreach (\App\Enums\CategoryKind::cases() as $option)
            <x-filter-chip :active="$kind === $option->value" wire:click="$set('kind', '{{ $option->value }}')">{{ __('categories.tabs.'.$option->value) }}</x-filter-chip>
        @endforeach
        <label class="ms-auto flex items-center gap-2 text-sm text-ink-secondary">
            <input type="checkbox" wire:model.live="archived" class="accent-brand"> {{ __('categories.show_archived') }}
        </label>
    </div>

    <x-card padding="p-0" class="overflow-hidden">
        @forelse ($this->categories as $category)
            <div wire:key="category-{{ $category->ulid }}" class="border-b border-subtle last:border-b-0">
                @include('livewire.categories.partials.row', ['category' => $category, 'nested' => false])
                @foreach ($category->children as $child)
                    <div wire:key="category-{{ $child->ulid }}">
                        @include('livewire.categories.partials.row', ['category' => $child, 'nested' => true])
                    </div>
                @endforeach
            </div>
        @empty
            <p class="px-5 py-8 text-center text-sm text-ink-muted">{{ __('categories.empty') }}</p>
        @endforelse
    </x-card>

    @canany(['transactions.edit'])
        <x-dialog name="category" :title="$form->editingId ? __('categories.edit') : ($form->parent ? __('categories.add_sub') : __('categories.add'))">
            <form wire:submit="save" class="flex flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input :label="__('categories.name_ar')" name="form.name_ar" wire:model="form.name_ar" dir="rtl" />
                    <x-input :label="__('categories.name_en')" name="form.name_en" wire:model="form.name_en" dir="ltr" />
                    @unless ($form->editingId)
                        <x-select :label="__('categories.parent')" name="form.parent" wire:model="form.parent">
                            <option value="">{{ __('categories.no_parent') }}</option>
                            @foreach ($this->parents as $parent)
                                <option wire:key="parent-{{ $parent->ulid }}" value="{{ $parent->ulid }}">{{ $parent->name() }}</option>
                            @endforeach
                        </x-select>
                    @endunless
                    @if ($form->kind === 'expense')
                        <x-select :label="__('categories.cost_behavior')" name="form.cost_behavior" wire:model="form.cost_behavior">
                            @foreach (\App\Enums\CostBehavior::cases() as $behavior)
                                <option value="{{ $behavior->value }}">{{ $behavior->label() }}</option>
                            @endforeach
                        </x-select>
                    @endif
                </div>
                <fieldset class="flex flex-col gap-2">
                    <legend class="pb-2 text-sm font-bold text-ink">{{ __('categories.icon') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Models\Category::ICONS as $key => $path)
                            <label wire:key="icon-{{ $key }}" @class([
                                'flex size-11 cursor-pointer items-center justify-center rounded-xl border',
                                'border-2 border-brand bg-positive-bg text-positive' => $form->icon === $key,
                                'border-line text-ink-body hover:bg-raised' => $form->icon !== $key,
                            ])>
                                <input type="radio" wire:model.live="form.icon" value="{{ $key }}" class="sr-only">
                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-label="{{ $key }}"><path d="{{ $path }}"/></svg>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="flex justify-end gap-2">
                    <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('categories.cancel') }}</x-button>
                    <x-button type="submit">{{ __('categories.save') }}</x-button>
                </div>
            </form>
        </x-dialog>

        @php($archivingCategory = $archiving ? \App\Models\Category::query()->where('ulid', $archiving)->first() : null)
        <x-dialog name="archive-category" :title="__('categories.archive_title', ['name' => $archivingCategory?->name()])">
            <p class="text-sm leading-relaxed text-ink-body">{{ __('categories.archive_text') }}</p>
            <div class="flex justify-end gap-2">
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('categories.cancel') }}</x-button>
                <x-button variant="danger" wire:click="archive">{{ __('categories.archive') }}</x-button>
            </div>
        </x-dialog>
    @endcanany
</div>
