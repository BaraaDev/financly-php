@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
])

@php
    $base = 'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-button font-bold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand disabled:cursor-not-allowed disabled:opacity-50';
    $sizes = [
        'sm' => 'h-9 px-4 text-sm',
        'md' => 'h-11 px-5 text-sm',
        'lg' => 'h-12 px-6 text-[15px]',
    ];
    $variants = [
        'primary' => 'bg-brand text-on-brand hover:bg-brand-hover',
        'secondary' => 'border border-line bg-raised text-ink hover:border-line-strong',
        'ghost' => 'text-ink hover:bg-raised',
        'danger' => 'bg-danger text-white hover:opacity-90 dark:text-canvas',
        'danger-soft' => 'bg-danger-bg text-danger hover:opacity-90',
    ];
    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['primary']);
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
