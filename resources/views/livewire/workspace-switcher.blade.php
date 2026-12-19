<div x-data="{ open: false }" class="relative">
    <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" aria-haspopup="true"
        class="flex w-full items-center gap-2.5 rounded-3xl bg-raised px-3 py-2.5 text-start shadow-soft">
        <span class="flex size-8 shrink-0 items-center justify-center rounded-full font-bold text-white" style="background: {{ $workspace->color() }}">{{ mb_substr($workspace->name, 0, 1) }}</span>
        <span class="flex min-w-0 flex-1 flex-col">
            <span class="truncate text-sm font-bold text-ink">{{ $workspace->name }}</span>
            <span class="text-xs text-ink-muted">{{ $workspace->type->label() }} · <span dir="ltr">{{ $workspace->base_currency }}</span></span>
        </span>
        <svg class="size-4 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M8 10l4-4 4 4M8 14l4 4 4-4"/></svg>
    </button>

    <div x-show="open" x-cloak x-transition.opacity.duration.150ms x-on:click.outside="open = false"
        class="absolute inset-x-0 top-full z-30 mt-2 flex flex-col gap-1 rounded-3xl border border-line bg-raised p-2 shadow-lg">
        @foreach ($this->workspaces as $item)
            <a href="{{ route('dashboard', $item) }}" wire:navigate.hover wire:key="ws-{{ $item->id }}" @class([
                'flex items-center gap-2.5 rounded-full px-3 py-2 text-sm hover:bg-subtle',
                'bg-positive-bg font-bold' => $item->is($workspace),
                'opacity-60' => $item->isArchived(),
            ])>
                <span class="size-2.5 shrink-0 rounded-full" style="background: {{ $item->color() }}"></span>
                <span class="flex-1 truncate">{{ $item->name }}</span>
                @if ($item->isArchived())
                    <x-pill>{{ __('workspaces.archived') }}</x-pill>
                @endif
            </a>
        @endforeach

        <label class="flex items-center gap-2 px-2.5 py-2 text-xs text-ink-secondary">
            <input type="checkbox" wire:model.live="showArchived" class="accent-brand"> {{ __('workspaces.show_archived') }}
        </label>

        <a href="{{ route('workspaces.create') }}" wire:navigate.hover class="rounded-full border border-dashed border-line-strong px-3 py-2 text-center text-sm font-bold text-ink">+ {{ __('workspaces.new') }}</a>
    </div>
</div>
