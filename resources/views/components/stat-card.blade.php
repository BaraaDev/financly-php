@props([
    'label',
    'value',
    'tone' => null,
    'variant' => 'light',
    'suffix' => null,
    'chip' => 'neutral',
])

{{-- Variants: "light" is a plain card, "dark" the green hero card, "flat" sits straight on the page with its label as a chip (on phones, where the flat ones stand two to a row, each gets a small tile). --}}
@php
    $hero = $variant === 'dark';
    $flat = $variant === 'flat';
    $toneClass = match ($tone) {
        'positive' => $hero ? '' : 'text-positive',
        'danger' => 'text-danger',
        'muted' => 'text-ink-secondary',
        default => $hero ? '' : 'text-ink',
    };
@endphp

<div {{ $attributes->class([
    'flex min-w-0 flex-col gap-2',
    '@container rounded-card px-4 py-4 sm:px-6 sm:py-5' => ! $flat,
    'max-sm:rounded-3xl max-sm:bg-surface max-sm:p-3.5' => $flat,
    'grad-meadow' => $hero,
    'border border-line bg-surface' => ! $hero && ! $flat,
]) }}>
    @if ($flat)
        <x-pill :tone="$chip" class="self-start">{{ $label }}</x-pill>
    @else
        <span @class(['text-sm', 'opacity-80' => $hero, 'text-ink-secondary' => ! $hero])>{{ $label }}</span>
    @endif
    <span class="flex flex-wrap items-baseline gap-x-1.5">
        <span @class(['tabular dot-matrix leading-none', 'text-[22px] sm:text-[34px]' => $flat, 'text-[length:clamp(1.125rem,15cqi,1.875rem)] [overflow-wrap:anywhere]' => ! $flat, $toneClass]) dir="ltr" x-data x-init="window.countUp?.($el)">{{ $value }}</span>
        @if ($suffix)
            <span @class(['text-sm', 'max-sm:text-xs' => $flat, 'opacity-80' => $hero, 'text-ink-muted' => ! $hero])>{{ $suffix }}</span>
        @endif
    </span>
    @isset($footer)
        <span @class(['text-sm', 'max-sm:text-xs' => $flat, 'opacity-80' => $hero, 'text-ink-secondary' => ! $hero])>{{ $footer }}</span>
    @endisset
</div>
