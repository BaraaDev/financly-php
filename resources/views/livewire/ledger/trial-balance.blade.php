<div class="flex flex-col gap-5">
    @include('livewire.ledger._tabs', ['active' => 'trial'])

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('nav.trial_balance') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ __('ledger_ui.in_base', ['currency' => $workspace->base_currency]) }}</span>
        </div>
        <div class="w-48"><x-input :label="__('ledger_ui.as_of')" name="asOf" type="date" wire:model.live="asOf" /></div>
    </div>

    <x-card padding="p-0" class="overflow-hidden">
        <div class="flex items-center justify-between px-5 pt-5 pb-2">
            <h2 class="text-lg">{{ __('nav.trial_balance') }}</h2>
            @if ($this->report->isBalanced())
                <x-pill tone="positive" icon="check">{{ __('ledger_ui.balanced') }}</x-pill>
            @else
                <x-pill tone="danger" icon="alert">{{ __('ledger_ui.not_balanced') }}</x-pill>
            @endif
        </div>
        @if ($this->report->rows === [])
            <x-empty-state :title="__('ledger_ui.no_entries')" icon="M4 19V9M10 19V5M16 19v-7M22 19H2">{{ __('ledger_ui.no_entries_text') }}</x-empty-state>
        @else
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('ledger_ui.account') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-end">{{ __('enums.side.debit') }}</th>
                        <th class="border-b border-line px-5 py-2.5 text-end">{{ __('enums.side.credit') }}</th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($this->report->rows as $row)
                        <tr wire:key="tb-{{ $row['account']->id }}" class="grid grid-cols-2 gap-x-3 gap-y-1.5 border-b border-subtle px-4 py-3 sm:table-row sm:p-0">
                            <td class="col-span-2 font-bold sm:px-5 sm:py-3 sm:font-normal"><span class="tabular font-normal text-ink-muted">{{ $row['account']->code }}</span> · {{ $row['account']->name() }}</td>
                            <td class="sm:px-3 sm:py-3 sm:text-end"><span class="me-1.5 text-xs text-ink-muted sm:hidden">{{ __('enums.side.debit') }}</span>@if ($row['debit_minor']) <x-money :money="\Brick\Money\Money::ofMinor($row['debit_minor'], $workspace->base_currency)" /> @else — @endif</td>
                            <td class="sm:px-5 sm:py-3 sm:text-end"><span class="me-1.5 text-xs text-ink-muted sm:hidden">{{ __('enums.side.credit') }}</span>@if ($row['credit_minor']) <x-money :money="\Brick\Money\Money::ofMinor($row['credit_minor'], $workspace->base_currency)" /> @else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="block sm:table-footer-group">
                    <tr class="grid grid-cols-2 gap-x-3 gap-y-1.5 border-t-2 border-ink px-4 py-3 font-bold sm:table-row sm:p-0">
                        <td class="col-span-2 sm:px-5 sm:py-3">{{ __('ledger_ui.total') }}</td>
                        <td class="sm:px-3 sm:py-3 sm:text-end"><span class="me-1.5 text-xs font-normal text-ink-muted sm:hidden">{{ __('enums.side.debit') }}</span><x-money :money="$this->report->totalDebit()" /></td>
                        <td class="sm:px-5 sm:py-3 sm:text-end"><span class="me-1.5 text-xs font-normal text-ink-muted sm:hidden">{{ __('enums.side.credit') }}</span><x-money :money="$this->report->totalCredit()" /></td>
                    </tr>
                </tfoot>
            </x-table>
        @endif
    </x-card>
</div>
