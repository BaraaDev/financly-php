@props(['title', 'icon' => 'M3 6h18v13H3zM3 10h18'])

<div {{ $attributes->class('flex flex-col items-center gap-3 px-6 py-10 text-center') }}>
    <span class="flex size-16 items-center justify-center rounded-full bg-accent text-on-accent">
        <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
    </span>
    <p class="text-lg font-bold text-ink">{{ $title }}</p>
    @if ($slot->isNotEmpty())
        <div class="max-w-sm text-sm leading-relaxed text-ink-secondary">{{ $slot }}</div>
    @endif
    @isset($action)
        <div class="pt-1">{{ $action }}</div>
    @endisset
</div>
