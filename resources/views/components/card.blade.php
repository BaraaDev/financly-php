@props(['padding' => 'p-5 sm:p-6'])

<div {{ $attributes->class('min-w-0 rounded-card border border-line bg-surface '.$padding) }}>
    {{ $slot }}
</div>
