@props(['label', 'value', 'percent', 'tone' => 'positive'])

@php
    $fill = match ($tone) {
        'danger' => 'bg-danger',
        'warning' => 'bg-warning',
        'gold' => 'bg-gold',
        default => 'bg-brand',
    };
@endphp

<div {{ $attributes->class('flex flex-col gap-2') }}>
    <div class="flex items-baseline justify-between gap-3">
        <span class="truncate text-sm text-ink-body">{{ $label }}</span>
        <span class="tabular text-sm font-bold text-ink" dir="ltr">{{ $value }}</span>
    </div>
    <div class="flex h-2 overflow-hidden rounded-full bg-subtle" role="presentation">
        <div class="{{ $fill }} rounded-full" style="width: {{ max(2, min(100, $percent)) }}%"></div>
    </div>
</div>
