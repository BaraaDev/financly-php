{{-- The debts card: owed to me / I owe as gradient tiles, the net, the debt late the longest and what falls due in 30 days. --}}
@php
    use App\Support\Money\MoneyFormatter;

    $summary = $debts['summary'];
    $overdue = $debts['most_overdue'];
    $locale = app()->getLocale();
@endphp

<x-card class="flex flex-col gap-4" data-card="debts">
    <div class="flex items-center justify-between gap-3">
        <h2 class="text-lg">{{ __('dashboard.debts') }}</h2>
        <a href="{{ route('debts.index', $workspace) }}" wire:navigate.hover class="{{ $cardLink }}">{{ __('dashboard.details') }}</a>
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div class="grad-sun flex min-h-[128px] min-w-0 flex-col justify-between gap-3 rounded-3xl p-4">
            <span class="text-sm font-bold">{{ __('debts.dashboard.owed_to_me') }}</span>
            <span class="tabular dot-matrix text-[26px] leading-none" dir="ltr" x-data x-init="window.countUp?.($el)">{{ MoneyFormatter::whole($summary['owed_to_me']) }}</span>
        </div>
        <div class="grad-teal flex min-h-[128px] min-w-0 flex-col justify-between gap-3 rounded-3xl p-4">
            <span class="text-sm font-bold">{{ __('debts.dashboard.i_owe') }}</span>
            <span class="tabular dot-matrix text-[26px] leading-none" dir="ltr" x-data x-init="window.countUp?.($el)">{{ MoneyFormatter::whole($summary['i_owe']) }}</span>
        </div>
    </div>

    <div class="flex items-center justify-between gap-3 rounded-2xl bg-raised px-4 py-3 text-sm">
        <span class="text-ink-secondary">{{ $summary['net']->isNegative() ? __('debts.dashboard.net_negative') : __('debts.dashboard.net_positive') }}</span>
        <span class="tabular font-bold text-ink" dir="ltr">{{ MoneyFormatter::wholeSigned($summary['net']) }}</span>
    </div>

    @if ($overdue)
        <a href="{{ route('debts.show', [$workspace, $overdue['debt']]) }}" wire:navigate.hover class="flex items-center gap-2 rounded-2xl bg-danger-bg px-4 py-3 text-sm font-bold text-danger">
            <svg class="size-[18px] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/></svg>
            {{ __('debts.dashboard.most_overdue_'.$overdue['debt']->direction->value, [
                'party' => $overdue['debt']->party->name,
                'amount' => MoneyFormatter::whole($overdue['amount']).' '.MoneyFormatter::currencyLabel($overdue['amount']->getCurrency()->getCurrencyCode()),
            ]) }}
        </a>
    @endif

    <div class="flex flex-col">
        <span class="pb-1 text-xs text-ink-muted">{{ __('debts.dashboard.due_30') }}</span>
        @forelse ($debts['upcoming'] as $installment)
            @php
                $debt = $installment->debt;
                $amount = $installment->remaining($debt->currency);
            @endphp
            <a wire:key="upcoming-{{ $installment->id }}" href="{{ route('debts.show', [$workspace, $debt]) }}" wire:navigate.hover class="flex items-center justify-between gap-3 border-b border-subtle py-2.5 last:border-b-0">
                <span class="flex min-w-0 flex-col">
                    <span class="truncate text-sm font-bold text-ink">{{ $debt->party->name }} · {{ $debt->title }}</span>
                    <span class="text-xs text-ink-secondary">{{ $debt->direction->label() }} · {{ $installment->due_on->locale($locale)->translatedFormat('j F') }}</span>
                </span>
                <span @class(['tabular font-bold', 'text-positive' => $debt->direction->isOwedToMe(), 'text-ink' => ! $debt->direction->isOwedToMe()]) dir="ltr">
                    {{ $debt->direction->isOwedToMe() ? '+' : '−' }}{{ MoneyFormatter::whole($amount) }}
                </span>
            </a>
        @empty
            <p class="py-2 text-sm text-ink-muted">{{ __('debts.dashboard.none_due') }}</p>
        @endforelse
    </div>
</x-card>
