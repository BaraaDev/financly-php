<div @class(['flex items-center gap-3 px-5 py-3', 'ps-14 bg-raised/40' => $nested])>
    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-raised text-ink-body">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $category->iconPath() }}"/></svg>
    </span>
    <span class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
        <span class="truncate font-bold text-ink">{{ $category->name() }}</span>
        @if ($category->cost_behavior)
            <x-pill :tone="$category->cost_behavior->value === 'fixed' ? 'info' : 'neutral'">{{ $category->cost_behavior->label() }}</x-pill>
        @endif
        @if ($category->isArchived())
            <x-pill>{{ __('categories.archived') }}</x-pill>
        @endif
    </span>
    <span class="flex flex-wrap justify-end gap-1">
        @can('update', $category)
            @if (! $nested && ! $category->isArchived())
                <x-button variant="ghost" size="sm" wire:click="create('{{ $category->ulid }}')">+ {{ __('categories.add_sub') }}</x-button>
            @endif
            <x-button variant="secondary" size="sm" wire:click="edit('{{ $category->ulid }}')">{{ __('categories.edit') }}</x-button>
            @if ($category->isArchived())
                <x-button variant="ghost" size="sm" wire:click="restore('{{ $category->ulid }}')">{{ __('categories.restore') }}</x-button>
            @else
                <x-button variant="ghost" size="sm" wire:click="delete('{{ $category->ulid }}')">{{ __('categories.delete') }}</x-button>
            @endif
        @endcan
    </span>
</div>
