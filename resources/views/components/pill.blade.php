@props(['tone' => 'neutral', 'icon' => null])

@php
    $tones = [
        'neutral' => 'bg-subtle text-ink-secondary',
        'accent' => 'bg-accent text-on-accent',
        'positive' => 'bg-positive-bg text-positive',
        'warning' => 'bg-warning-bg text-warning',
        'danger' => 'bg-danger-bg text-danger',
        'info' => 'bg-info-bg text-info',
        'family' => 'bg-family-bg text-family',
        'gold' => 'bg-gold-bg text-gold',
    ];
    $icons = [
        'check' => 'M5 12l5 5 9-10',
        'alert' => 'M12 7v6M12 17h.01',
        'clock' => 'M12 8v4l3 2',
        'lock' => 'M8 11V7a4 4 0 0 1 8 0v4M5 11h14v10H5z',
    ];
@endphp

<span {{ $attributes->class('inline-flex h-6 items-center gap-1 whitespace-nowrap rounded-full px-2.5 text-xs font-bold '.($tones[$tone] ?? $tones['neutral'])) }}>
    @if ($icon && isset($icons[$icon]))
        <svg class="size-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$icon] }}"/></svg>
    @endif
    {{ $slot }}
</span>
