@props(['tone' => null])

<button
    type="button"
    role="menuitem"
    {{ $attributes->class([
        'flex min-h-10 items-center rounded-full px-3.5 py-2 text-start text-sm transition-colors hover:bg-subtle',
        'text-danger' => $tone === 'danger',
        'text-ink-body hover:text-ink' => $tone !== 'danger',
    ]) }}
>
    {{ $slot }}
</button>
