@props(['tone' => 'info', 'title' => null])

@php
    $tones = [
        'info' => 'bg-info-bg text-info',
        'positive' => 'bg-positive-bg text-positive',
        'warning' => 'bg-warning-bg text-warning',
        'danger' => 'bg-danger-bg text-danger',
    ];
    $role = $tone === 'danger' ? 'alert' : 'status';
@endphp

<div role="{{ $role }}" {{ $attributes->class('flex gap-3 rounded-2xl px-4 py-3 text-sm leading-relaxed '.($tones[$tone] ?? $tones['info'])) }}>
    <svg class="mt-0.5 size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/></svg>
    <div class="flex flex-col gap-1">
        @if ($title)
            <p class="font-bold">{{ $title }}</p>
        @endif
        <div>{{ $slot }}</div>
    </div>
</div>
