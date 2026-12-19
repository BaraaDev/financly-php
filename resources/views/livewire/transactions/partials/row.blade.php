@php
    use App\Support\Money\MoneyFormatter;

    $kind = $transaction->kind->value;
    $baseCurrency = $workspace->base_currency;
    $icon = match ($kind) {
        'transfer' => 'M4 7h13l-3-3M20 17H7l3 3',
        'income' => $transaction->category?->icon && $transaction->category->icon !== 'dots' ? $transaction->category->iconPath() : 'M12 19V5M6 11l6-6 6 6',
        default => $transaction->category?->iconPath() ?? 'M5 12h.01M12 12h.01M19 12h.01',
    };
    $subtitle = collect([
        $transaction->isScheduled() ? __('transactions.scheduled', ['date' => $transaction->occurred_on->locale(app()->getLocale())->translatedFormat('j F')]) : null,
        $transaction->category?->cost_behavior?->value === 'fixed' && $transaction->recurring_rule_id ? __('transactions.fixed') : null,
        $transaction->recurringRule ? __('transactions.recurring_label', ['frequency' => $transaction->recurringRule->frequency->label()]) : null,
        $transaction->attachments_count === 1 ? __('transactions.receipt_attached') : null,
        $transaction->attachments_count > 1 ? __('transactions.attachments_count', ['count' => $transaction->attachments_count]) : null,
        $transaction->currency !== $baseCurrency && ! $transaction->isTransfer()
            ? __('transactions.rate_note', ['rate' => MoneyFormatter::rate(\Brick\Math\BigDecimal::of($transaction->rate)), 'amount' => MoneyFormatter::number($transaction->base_amount).' '.MoneyFormatter::currencyLabel($baseCurrency)])
            : null,
        $transaction->note && ! $transaction->recurringRule && $transaction->attachments_count === 0 ? $transaction->note : null,
    ])->filter()->implode(' · ');
    $sign = match ($kind) {
        'income' => '+',
        'expense' => '−',
        default => '',
    };
    $currencyPrefix = $transaction->currency !== $baseCurrency ? MoneyFormatter::currencyLabel($transaction->currency).' ' : '';
    $accountText = $transaction->isTransfer()
        ? $transaction->moneyAccount->name.' '.(app()->getLocale() === 'ar' ? '←' : '→').' '.$transaction->toMoneyAccount?->name
        : $transaction->moneyAccount->name;
    // On phones the category, account and party columns fold into one line under the description.
    $phoneLine = collect([$transaction->isTransfer() ? __('transactions.transfer_pill') : $transaction->category?->name(), $accountText, $transaction->party?->name])->filter()->implode(' · ');
@endphp

<tr wire:key="transaction-{{ $transaction->ulid }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 border-b border-subtle px-4 py-3 last:border-b-0 hover:bg-raised/40 sm:table-row sm:p-0">
    <td class="min-w-0 sm:max-w-[360px] sm:px-5 sm:py-3">
        <a href="{{ route('transactions.show', [$workspace, $transaction]) }}" wire:navigate.hover class="flex items-center gap-3">
            <span @class([
                'flex size-11 shrink-0 items-center justify-center rounded-xl',
                'bg-positive-bg text-positive' => $kind === 'income',
                'bg-raised text-ink-body' => $kind !== 'income',
            ])>
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icon }}"/></svg>
            </span>
            <span class="flex min-w-0 flex-col">
                <span class="truncate font-bold text-ink">{{ $transaction->description }}</span>
                <span class="truncate text-xs text-ink-muted sm:hidden">{{ $phoneLine }}</span>
                @if ($subtitle !== '')
                    <span class="truncate text-xs text-ink-secondary sm:text-sm">{{ $subtitle }}</span>
                @endif
            </span>
        </a>
    </td>
    <td class="px-3 py-3 max-sm:hidden">
        @if ($transaction->isTransfer())
            <x-pill>{{ __('transactions.transfer_pill') }}</x-pill>
        @else
            <span class="text-ink-body">{{ $transaction->category?->name() }}</span>
        @endif
    </td>
    <td class="px-3 py-3 text-ink-body max-sm:hidden">{{ $accountText }}</td>
    <td class="px-3 py-3 text-ink-body max-sm:hidden">{{ $transaction->party?->name ?? '—' }}</td>
    <td class="text-end sm:px-5 sm:py-3">
        <span @class(['tabular font-bold', 'text-positive' => $kind === 'income', 'text-ink' => $kind !== 'income']) dir="ltr">{{ $sign }}{{ $currencyPrefix }}{{ MoneyFormatter::number($transaction->amount) }}</span>
    </td>
</tr>
