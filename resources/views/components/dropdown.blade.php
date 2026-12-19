@props(['align' => 'end', 'width' => 'w-56'])

{{-- A menu under its trigger. The trigger slot holds the button (it can read "open"); the default slot holds x-dropdown-item entries. --}}
<div
    class="relative"
    x-data="{ open: false }"
    x-on:click.outside="open = false"
    x-on:keydown.escape="if (open) { $event.stopPropagation(); open = false }"
>
    <div x-on:click="open = ! open">{{ $trigger }}</div>

    <div
        x-show="open"
        x-cloak
        x-transition.opacity.duration.150ms
        x-on:click="open = false"
        role="menu"
        {{ $attributes->class(['absolute z-30 mt-2 flex flex-col gap-0.5 rounded-3xl border border-line bg-raised p-2 shadow-lg', $width, 'end-0' => $align === 'end', 'start-0' => $align !== 'end']) }}
    >
        {{ $slot }}
    </div>
</div>
