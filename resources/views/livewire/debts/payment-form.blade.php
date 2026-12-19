@php
    use App\Support\Money\MoneyFormatter;

    $direction = $debt->direction->value;
@endphp

<div>
    <x-dialog name="debt-payment" :title="__('debts.payment.title_'.$direction)">
        @if ($opened)
        <form wire:submit="save" class="flex flex-col gap-4">
            <p class="text-sm text-ink-secondary">{{ $debt->party->name }} · {{ $debt->title }} · {{ __('debts.payment.remaining', ['amount' => MoneyFormatter::number($debt->remaining()).' '.MoneyFormatter::currencyLabel($debt->currency)]) }}</p>

            <x-input name="amount" id="payment-amount" :label="__('debts.payment.amount')" wire:model.live.debounce.300ms="amount" inputmode="decimal" dir="ltr" :suffix="MoneyFormatter::currencyLabel($debt->currency)" />

            @if ($this->split !== [])
                <div class="rounded-xl bg-raised px-4 py-3 text-sm">
                    <p class="mb-1 font-bold text-ink">{{ __('debts.payment.split') }}</p>
                    <ul class="flex flex-col gap-0.5 text-ink-body">
                        @foreach ($this->split as $row)
                            <li wire:key="split-{{ $row['number'] }}">{{ __('debts.payment.split_row', $row) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-select name="money_account" id="payment-account" :label="__('debts.payment.account_'.$direction)" wire:model.live="money_account">
                @foreach ($this->accounts as $account)
                    <option wire:key="payment-account-{{ $account->ulid }}" value="{{ $account->ulid }}">{{ $account->name }} · {{ MoneyFormatter::currencyLabel($account->currency) }}</option>
                @endforeach
            </x-select>

            @if ($this->account && $this->account->currency !== $debt->currency)
                <x-input name="account_amount" id="payment-account-amount" :label="__('debts.payment.account_amount')" wire:model="account_amount" inputmode="decimal" dir="ltr" :suffix="MoneyFormatter::currencyLabel($this->account->currency)" />
            @endif

            <x-input name="paid_on" id="payment-date" type="date" :label="__('debts.payment.paid_on')" wire:model="paid_on" />
            <x-input name="note" id="payment-note" :label="__('debts.payment.note')" wire:model="note" />

            @if ($ledgerError)
                <x-alert tone="danger">{{ $ledgerError }}</x-alert>
            @endif

            <div class="flex gap-2">
                <x-button type="submit">{{ __('debts.payment.save') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </form>
        @endif
    </x-dialog>
</div>
