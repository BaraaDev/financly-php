@props(['name', 'title'])

{{-- Opened with $dispatch('open-dialog', '{{ $name }}'); renders as a bottom sheet on phones.
     Livewire's $this->dispatch() sends the name as ['name'], Alpine's $dispatch() as 'name'. --}}
<div
    x-data="{ open: false }"
    x-on:open-dialog.window="if ([].concat($event.detail)[0] === '{{ $name }}') open = true"
    x-on:close-dialog.window="open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-end justify-center bg-black/40 backdrop-blur-sm sm:items-center sm:p-6"
>
    <div
        role="dialog"
        aria-modal="true"
        aria-labelledby="dialog-{{ $name }}-title"
        x-on:click.outside="open = false"
        {{ $attributes->class('flex w-full max-w-lg flex-col gap-4 rounded-t-[2rem] bg-surface p-6 shadow-soft sm:rounded-card') }}
    >
        <h2 id="dialog-{{ $name }}-title" class="text-xl font-bold text-ink">{{ $title }}</h2>
        {{ $slot }}
    </div>
</div>
