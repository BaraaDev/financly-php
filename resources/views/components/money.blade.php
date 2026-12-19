@props([
    'money',
    'showPlus' => false,
    'tone' => null,
    'currencyClass' => 'text-[0.8em] font-normal text-ink-muted',
])

@php
    use App\Support\Money\MoneyFormatter;

    $toneClass = match ($tone ?? ($showPlus && $money->isPositive() ? 'positive' : null)) {
        'positive' => 'text-positive',
        'danger' => 'text-danger',
        'muted' => 'text-ink-secondary',
        default => '',
    };
@endphp

<span {{ $attributes->class('inline-flex items-baseline gap-1 whitespace-nowrap '.$toneClass) }}>
    <span class="tabular" dir="ltr">{{ MoneyFormatter::signed($money, $showPlus) }}</span>
    <span class="{{ $currencyClass }}">{{ MoneyFormatter::currencyLabel($money->getCurrency()->getCurrencyCode()) }}</span>
</span>
