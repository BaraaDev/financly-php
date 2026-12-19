@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'size' => 'lg',
    'variant' => 'field',
    'highlighted' => false,
])

{{--
    A select drawn in the app's style, with a search box once it has more than seven options.
    The native <select> stays in the page (visually hidden) and receives every attribute except class, so wire:model,
    plain forms, validation and tests keep working on it; the "selectMenu" Alpine component in app.js draws the rest.
    Sizes: sm, md, lg (form fields) and xl (as tall as an option tile). Variant "plain" has no border, for use inside another field.
--}}
@php
    $id ??= $name;
    $error = $name ? $errors->first($name) : null;
    $plain = $variant === 'plain';
    $sizes = [
        'sm' => 'h-9 rounded-full px-3 text-sm',
        'md' => 'h-11 rounded-full px-4 text-sm',
        'lg' => 'h-12 rounded-full px-4 text-base',
        'xl' => 'h-16 rounded-xl px-4 text-[15px]',
    ];
@endphp

<div {{ $attributes->only('class')->class(['min-w-0', 'flex flex-col gap-1.5' => $label !== null]) }}>
    @if ($label)
        <label id="{{ $id }}-label" for="{{ $id }}" class="text-sm font-bold text-ink">{{ $label }}</label>
    @endif

    <div
        class="relative"
        x-data="selectMenu"
        x-on:change="sync()"
        x-on:click.outside="close(false)"
        x-on:keydown.escape="if (open) { $event.stopPropagation(); close() }"
        x-on:resize.window="open && place()"
        x-on:scroll.window.capture="open && place()"
    >
        <select
            @if ($id) id="{{ $id }}" @endif
            @if ($name) name="{{ $name }}" @endif
            @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            {{ $attributes->except('class') }}
            class="sr-only"
            tabindex="-1"
            data-part="native"
            x-on:focus="$root.querySelector('[data-part=trigger]').focus()"
            x-on:field-sync="sync()"
        >
            {{ $slot }}
        </select>

        {{-- Not a <button>: inside a form, the only real buttons stay the form's own actions. --}}
        <div
            role="combobox"
            tabindex="0"
            data-part="trigger"
            x-on:click="toggle()"
            x-on:keydown.enter.prevent="toggle()"
            x-on:keydown.space.prevent="toggle()"
            x-on:keydown.arrow-down.prevent="show()"
            x-on:keydown.arrow-up.prevent="show()"
            x-bind:tabindex="disabled ? -1 : 0"
            x-bind:aria-disabled="disabled"
            x-bind:aria-expanded="open"
            aria-haspopup="listbox"
            @if ($label) aria-labelledby="{{ $id }}-label {{ $id }}-value" @endif
            @class([
                'flex w-full cursor-pointer items-center gap-2 text-start text-ink transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand aria-disabled:cursor-not-allowed aria-disabled:opacity-50',
                'min-h-7 font-bold' => $plain,
                ($sizes[$size] ?? $sizes['lg']).' border bg-raised' => ! $plain,
                'border-line hover:border-line-strong' => ! $plain && ! $error && ! $highlighted,
                'border-2 border-brand font-bold' => ! $plain && ! $error && $highlighted,
                'border-2 border-danger' => ! $plain && $error,
            ])
        >
            <span @if ($id) id="{{ $id }}-value" @endif class="min-w-0 flex-1 truncate" x-text="label">&nbsp;</span>
            <svg class="size-4 shrink-0 text-ink-muted transition-transform duration-200" x-bind:class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
        </div>

        <div
            data-part="panel"
            x-show="open"
            x-cloak
            x-transition.opacity.duration.150ms
            x-on:keydown.arrow-down.prevent="move(1)"
            x-on:keydown.arrow-up.prevent="move(-1)"
            x-on:keydown.enter.prevent="choose(filtered[active])"
            x-on:keydown.tab="close(false)"
            wire:ignore
            class="fixed z-[70] flex flex-col gap-1.5 rounded-3xl border border-line bg-raised p-2 text-sm font-normal shadow-lg"
        >
            <div x-show="searchable" class="flex h-10 shrink-0 items-center gap-2 rounded-full bg-subtle px-3.5">
                <svg class="size-4 shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                <input
                    data-part="search"
                    type="text"
                    x-model="query"
                    x-on:input.stop="active = 0"
                    x-on:change.stop
                    placeholder="{{ __('ui.search_options') }}"
                    aria-label="{{ __('ui.search_options') }}"
                    autocomplete="off"
                    class="min-w-0 flex-1 border-0 bg-transparent text-sm text-ink outline-none placeholder:text-ink-muted"
                >
            </div>

            <ul data-part="list" role="listbox" tabindex="-1" x-on:keydown.space.prevent="choose(filtered[active])" class="flex min-h-0 flex-1 flex-col gap-0.5 overflow-y-auto outline-none [scrollbar-width:thin]">
                <template x-for="(option, index) in filtered" x-bind:key="index + ':' + option.value">
                    <li
                        role="option"
                        x-bind:aria-selected="option.value === value"
                        x-bind:aria-disabled="option.disabled"
                        x-bind:data-active="index === active || null"
                        x-on:click="choose(option)"
                        x-on:mousemove="active = index"
                        class="flex min-h-10 shrink-0 cursor-pointer items-center gap-2 rounded-full px-3.5 py-2 text-ink-body aria-disabled:pointer-events-none aria-disabled:opacity-50 aria-selected:font-bold aria-selected:text-ink data-active:bg-subtle data-active:text-ink"
                    >
                        <span class="min-w-0 flex-1 truncate" x-text="option.label"></span>
                        <svg x-show="option.value === value" class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                    </li>
                </template>
                <li x-show="filtered.length === 0" class="px-3.5 py-3 text-center text-ink-muted">{{ __('ui.no_options') }}</li>
            </ul>
        </div>
    </div>

    @if ($error)
        <p id="{{ $id }}-error" class="text-sm text-danger">{{ $error }}</p>
    @endif
</div>
