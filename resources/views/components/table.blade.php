@props(['stacked' => false])

{{-- Wide tables scroll inside their own box so the page never scrolls sideways (FR-041).
     The box is "relative" so visually hidden labels in the cells scroll with it instead of widening the page.
     A "stacked" table is a plain block on phones: its rows arrange their own cells there (see the transactions list). --}}
<div {{ $attributes->class('relative overflow-x-auto') }}>
    <table @class(['w-full border-collapse text-sm', 'min-w-[640px]' => ! $stacked, 'block sm:table sm:min-w-[640px]' => $stacked])>
        {{ $slot }}
    </table>
</div>
