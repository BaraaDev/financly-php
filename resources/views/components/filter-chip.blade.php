@props(['active' => false, 'count' => null])

<button
    type="button"
    aria-pressed="{{ $active ? 'true' : 'false' }}"
    {{ $attributes->class([
        'inline-flex h-10 items-center gap-1.5 whitespace-nowrap rounded-full border px-4 text-sm transition data-loading:opacity-60',
        'border-brand bg-brand font-bold text-on-brand' => $active,
        'border-line bg-raised text-ink-body hover:border-line-strong' => ! $active,
    ]) }}
>
    {{ $slot }}@if ($count !== null) · <span class="tabular" dir="ltr">{{ $count }}</span>@endif
</button>
