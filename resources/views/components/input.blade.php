@props([
    'label' => null,
    'name',
    'id' => null,
    'hint' => null,
    'suffix' => null,
])

@php
    $id ??= $name;
    $error = $errors->first($name);
@endphp

@if ($attributes->get('type') === 'date')
    <x-date-picker :label="$label" :name="$name" :id="$id" :hint="$hint" :attributes="$attributes->except(['type', 'dir'])" />
@else
<div class="flex flex-col gap-1.5">
    @if ($label)
        <label for="{{ $id }}" class="text-sm font-bold text-ink">{{ $label }}</label>
    @endif

    <div @class([
        'flex h-12 items-center gap-2 rounded-field border bg-raised px-4 transition-colors focus-within:border-brand',
        'border-line' => ! $error,
        'border-2 border-danger' => $error,
    ])>
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            {{ $attributes->class('min-w-0 flex-1 border-0 bg-transparent text-base text-ink outline-none placeholder:text-ink-muted') }}
        >
        @if ($suffix)
            <span class="text-sm font-bold text-ink-secondary">{{ $suffix }}</span>
        @endif
    </div>

    @if ($error)
        <p id="{{ $id }}-error" class="text-sm text-danger">{{ $error }}</p>
    @elseif ($hint)
        <p class="text-xs text-ink-muted">{{ $hint }}</p>
    @endif
</div>
@endif
