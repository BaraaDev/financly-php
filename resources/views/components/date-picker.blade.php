@props([
    'label' => null,
    'name' => null,
    'id' => null,
    'hint' => null,
    'size' => 'lg',
    'variant' => 'field',
])

{{--
    A date field with the app's own calendar. <x-input type="date"> renders this.
    The native <input type="date"> stays in the page (visually hidden) and receives every attribute except class, so
    wire:model, min/max, validation and tests keep working on its ISO value; the "datePicker" Alpine component in app.js
    draws the rest. Sizes: sm and lg. Variant "plain" has no border, for use inside another field.
--}}
@php
    use App\Support\Finance\Clock;

    $id ??= $name;
    $error = $name ? $errors->first($name) : null;
    $plain = $variant === 'plain';
    $sizes = [
        'sm' => 'h-9 rounded-full px-3 text-sm',
        'lg' => 'h-12 rounded-field px-4 text-base',
    ];
    $dayStates = 'data-[state=idle]:hover:bg-subtle data-[state=idle]:hover:text-ink data-[state=outside]:text-ink-muted data-[state=outside]:hover:bg-subtle data-[state=selected]:bg-brand data-[state=selected]:font-bold data-[state=selected]:text-on-brand data-[state=today]:bg-accent data-[state=today]:font-bold data-[state=today]:text-on-accent dark:data-[state=today]:bg-transparent dark:data-[state=today]:text-accent dark:data-[state=today]:ring-1 dark:data-[state=today]:ring-accent dark:data-[state=today]:ring-inset';
    $roundButton = 'grid size-9 shrink-0 place-items-center rounded-full bg-subtle text-ink transition-colors hover:bg-line focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';
@endphp

<div {{ $attributes->only('class')->class(['min-w-0', 'flex flex-col gap-1.5' => $label !== null]) }}>
    @if ($label)
        <label id="{{ $id }}-label" for="{{ $id }}" class="text-sm font-bold text-ink">{{ $label }}</label>
    @endif

    <div
        class="relative"
        x-data="datePicker"
        data-today="{{ Clock::today()->toDateString() }}"
        x-on:change="sync()"
        x-on:click.outside="close(false)"
        x-on:keydown.escape="if (open) { $event.stopPropagation(); close() }"
        x-on:resize.window="open && place()"
        x-on:scroll.window.capture="open && place()"
    >
        <input
            type="date"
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

        {{-- Not a <button>: inside a form, the only real buttons outside the calendar stay the form's own actions. --}}
        <div
            role="combobox"
            tabindex="0"
            data-part="trigger"
            x-on:click="toggle()"
            x-on:keydown.enter.prevent="toggle()"
            x-on:keydown.space.prevent="toggle()"
            x-on:keydown.arrow-down.prevent="show()"
            x-bind:tabindex="disabled ? -1 : 0"
            x-bind:aria-disabled="disabled"
            x-bind:aria-expanded="open"
            aria-haspopup="dialog"
            @if ($label)
                aria-labelledby="{{ $id }}-label"
            @elseif ($attributes->has('aria-label'))
                aria-label="{{ $attributes->get('aria-label') }}"
            @endif
            @class([
                'flex w-full cursor-pointer items-center gap-2.5 text-start text-ink transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand aria-disabled:cursor-not-allowed aria-disabled:opacity-50',
                'min-h-7 font-bold' => $plain,
                ($sizes[$size] ?? $sizes['lg']).' border bg-raised' => ! $plain,
                'border-line hover:border-line-strong' => ! $plain && ! $error,
                'border-2 border-danger' => ! $plain && $error,
            ])
        >
            <span class="min-w-0 flex-1 truncate" x-bind:class="value === '' && 'font-normal text-ink-muted'" x-text="label || @js(__('ui.pick_date'))">&nbsp;</span>
            <svg class="size-[1.125rem] shrink-0 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="4.5"/><path d="M8 3v4M16 3v4M3.5 10.5h17"/></svg>
        </div>

        <div
            data-part="panel"
            role="dialog"
            aria-label="{{ $label ?? __('ui.pick_date') }}"
            x-show="open"
            x-cloak
            x-transition.opacity.duration.150ms
            x-on:keydown.tab="leave($event)"
            wire:ignore
            class="fixed z-[70] flex flex-col gap-3 overflow-y-auto rounded-3xl border border-line bg-raised p-3 text-sm font-normal text-ink shadow-lg [scrollbar-width:thin]"
        >
            <div class="flex shrink-0 items-center gap-1.5">
                <button
                    type="button"
                    x-on:click="view = view === 'days' ? 'months' : 'days'"
                    x-bind:aria-expanded="view === 'months'"
                    aria-label="{{ __('ui.choose_month') }}"
                    class="flex h-9 min-w-0 flex-1 items-center gap-1.5 rounded-full px-3 text-start text-base transition-colors hover:bg-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                >
                    <span class="tabular truncate" x-text="view === 'days' ? title : year"></span>
                    <svg class="size-4 shrink-0 text-ink-muted transition-transform duration-200" x-bind:class="view === 'months' && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                </button>
                <button type="button" x-on:click="step(-1)" aria-label="{{ __('ui.previous') }}" class="{{ $roundButton }}">
                    <svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 6l-6 6 6 6"/></svg>
                </button>
                <button type="button" x-on:click="step(1)" aria-label="{{ __('ui.next') }}" class="{{ $roundButton }}">
                    <svg class="size-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>
                </button>
            </div>

            {{-- Both views share one grid cell, so the panel keeps the height of the days while the months are shown. --}}
            <div class="grid shrink-0 *:col-start-1 *:row-start-1">
                <div class="flex flex-col gap-1" x-bind:class="view === 'days' || 'invisible'">
                    <div class="grid grid-cols-7 text-center text-xs text-ink-muted" aria-hidden="true">
                        <template x-for="weekday in weekdays" x-bind:key="weekday.long">
                            <span class="py-1" x-text="weekday.short" x-bind:title="weekday.long"></span>
                        </template>
                    </div>
                    <div
                        data-part="days"
                        role="listbox"
                        tabindex="0"
                        x-bind:aria-label="title"
                        x-on:keydown="key($event)"
                        class="group grid grid-cols-7 gap-y-0.5 rounded-2xl outline-none"
                    >
                        <template x-for="day in days" x-bind:key="day.iso">
                            <div
                                role="option"
                                x-bind:aria-label="day.label"
                                x-bind:aria-selected="day.state === 'selected'"
                                x-bind:aria-disabled="day.blocked"
                                x-bind:data-state="day.state"
                                x-bind:data-cursor="day.iso === cursor || null"
                                x-on:click="choose(day.iso)"
                                x-text="day.day"
                                class="tabular mx-auto grid size-10 cursor-pointer place-items-center rounded-full text-ink-body transition-colors aria-disabled:pointer-events-none aria-disabled:opacity-30 group-focus-visible:data-cursor:outline-2 group-focus-visible:data-cursor:outline-offset-1 group-focus-visible:data-cursor:outline-brand {{ $dayStates }}"
                            ></div>
                        </template>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-1.5" x-bind:class="view === 'months' || 'invisible'">
                    <template x-for="item in months" x-bind:key="item.index">
                        <button
                            type="button"
                            x-on:click="pickMonth(item.index)"
                            x-bind:data-state="item.state"
                            x-bind:aria-pressed="item.state === 'selected'"
                            x-text="item.label"
                            class="grid place-items-center rounded-2xl px-1 text-ink-body transition-colors focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand {{ $dayStates }}"
                        ></button>
                    </template>
                </div>
            </div>

            <div class="flex shrink-0 items-center justify-between gap-2 border-t border-subtle pt-3">
                <button type="button" x-on:click="choose(today)" x-bind:disabled="blocked(today)" class="h-9 rounded-full bg-subtle px-4 font-bold text-ink transition-colors hover:bg-line focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:pointer-events-none disabled:opacity-40">{{ __('ui.today') }}</button>
                <button type="button" x-show="clearable && value !== ''" x-on:click="write('')" class="h-9 rounded-full px-3 text-ink-secondary transition-colors hover:bg-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand">{{ __('ui.clear') }}</button>
            </div>
        </div>
    </div>

    @if ($error)
        <p id="{{ $id }}-error" class="text-sm text-danger">{{ $error }}</p>
    @elseif ($hint)
        <p class="text-xs text-ink-muted">{{ $hint }}</p>
    @endif
</div>
