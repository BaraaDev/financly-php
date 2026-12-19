@props([
    'balance',
    'variant' => 'full',
    'href' => null,
    'selected' => false,
])

@php
    use App\Support\Money\MoneyFormatter;

    $account = $balance->account;
    $compact = $variant === 'compact';
    $isCard = $account->kind->isLiability();
    $unrealized = $balance->unrealizedDifference();

    if ($isCard) {
        $subtitle = collect([
            $account->credit_limit ? __('accounts.card_limit', ['limit' => MoneyFormatter::whole($account->credit_limit)]) : null,
            $account->payment_day ? __('accounts.card_payment_day', ['day' => $account->payment_day]) : null,
        ])->filter()->implode(' · ');
    } elseif ($balance->isForeign()) {
        $subtitle = $balance->rate ? __('accounts.rate_label', ['rate' => MoneyFormatter::rate($balance->rate->rate)]) : __('accounts.rate_missing');
    } else {
        $activity = match (true) {
            $balance->lastActivityOn === null => __('accounts.no_activity'),
            $balance->lastActivityOn->isSameDay(\App\Support\Finance\Clock::today()) => __('accounts.last_activity_today'),
            default => __('accounts.last_activity', ['date' => $balance->lastActivityOn->locale(app()->getLocale())->translatedFormat('j F')]),
        };
        $subtitle = collect([
            $activity,
            $account->low_balance ? __('accounts.low_balance_alert', ['amount' => MoneyFormatter::whole($account->low_balance)]) : null,
        ])->filter()->implode(' · ');
    }

    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }}
    @if ($href) href="{{ $href }}" wire:navigate.hover @endif
    @if ($selected) aria-current="true" @endif
    {{ $attributes->class([
        'flex items-center gap-3.5',
        'rounded-3xl border bg-surface px-5 py-4 transition-colors' => ! $compact,
        'border-2 border-brand' => ! $compact && $selected,
        'border-line hover:border-line-strong' => ! $compact && ! $selected,
        'py-3' => $compact,
    ]) }}
>
    <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-raised text-ink-body">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $account->kind->icon() }}"/></svg>
    </span>

    <span class="flex min-w-0 flex-1 flex-col">
        <span class="truncate font-bold text-ink">{{ $account->name }}</span>
        @if ($compact)
            <span class="self-start text-xs text-ink-muted" dir="ltr">{{ $balance->isForeign() ? (MoneyFormatter::currencyLabel($account->currency) !== $account->currency ? MoneyFormatter::currencyLabel($account->currency) : '').MoneyFormatter::number($balance->balance).' · '.$account->currency : $account->currency }}</span>
        @else
            <span class="truncate text-sm text-ink-secondary">
                {{ $subtitle }}
                @if ($unrealized && ! $unrealized->isZero())
                    · <span @class(['text-danger' => $unrealized->isNegative(), 'text-positive' => $unrealized->isPositive()])>{{ __('accounts.unrealized', ['amount' => '']) }}<span dir="ltr">{{ MoneyFormatter::wholeSigned($unrealized, true) }}</span></span>
                @endif
            </span>
        @endif
    </span>

    <span class="flex shrink-0 flex-col items-end gap-0.5 text-end">
        @if ($compact)
            <span @class(['tabular font-bold', 'text-danger' => $balance->balance->isNegative()]) dir="ltr">
                {{ $balance->currentBaseValue ? MoneyFormatter::wholeSigned($balance->currentBaseValue) : MoneyFormatter::wholeSigned($balance->balance) }}
            </span>
            @if ($balance->isBelowLowBalance())
                <x-pill tone="warning" icon="alert">{{ __('accounts.below_low_balance') }}</x-pill>
            @endif
        @else
            <span @class(['tabular text-lg font-bold', 'text-danger' => $balance->balance->isNegative() && ! $isCard, 'text-ink' => ! $balance->balance->isNegative() || $isCard]) dir="ltr">
                {{ $balance->isForeign() ? MoneyFormatter::currencyLabel($account->currency).' ' : '' }}{{ MoneyFormatter::signed($balance->balance) }}
            </span>
            @if ($balance->isForeign())
                <span class="text-sm text-ink-secondary">
                    @if ($balance->currentBaseValue)
                        <span class="tabular" dir="ltr">{{ MoneyFormatter::wholeSigned($balance->currentBaseValue) }}</span>
                        {{ MoneyFormatter::currencyLabel($balance->currentBaseValue->getCurrency()->getCurrencyCode()) }}
                    @else
                        <x-pill tone="warning">{{ __('accounts.rate_missing') }}</x-pill>
                    @endif
                </span>
            @elseif ($isCard && $balance->balance->isZero())
                <x-pill tone="positive">{{ __('accounts.paid_off') }}</x-pill>
            @else
                <span class="text-xs font-bold text-ink-muted" dir="ltr">{{ $account->currency }}</span>
            @endif
            @if ($balance->isBelowLowBalance())
                <x-pill tone="warning" icon="alert">{{ __('accounts.below_low_balance') }}</x-pill>
            @endif
        @endif
    </span>
</{{ $tag }}>
