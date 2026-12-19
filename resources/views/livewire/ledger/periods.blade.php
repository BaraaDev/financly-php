<div class="flex flex-col gap-5">
    @include('livewire.ledger._tabs', ['active' => 'periods'])

    <h1 class="text-[30px] font-light">{{ __('nav.periods') }}</h1>

    <x-alert tone="info">{{ __('ledger_ui.periods_note') }}</x-alert>

    <x-card padding="p-0" class="overflow-hidden">
        <x-table stacked>
            <thead class="max-sm:hidden">
                <tr class="text-xs font-bold text-ink-muted">
                    <th class="border-b border-line px-5 py-2.5 text-start">{{ __('ledger_ui.period') }}</th>
                    <th class="border-b border-line px-3 py-2.5 text-start">{{ __('members.status') }}</th>
                    <th class="border-b border-line px-3 py-2.5 text-start">{{ __('ledger_ui.closed_by') }}</th>
                    <th class="border-b border-line px-5 py-2.5"><span class="sr-only">{{ __('members.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="block sm:table-row-group">
                @foreach ($this->periods as $period)
                    <tr wire:key="period-{{ $period->id }}" class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 border-b border-subtle px-4 py-3 last:border-b-0 sm:table-row sm:p-0">
                        <td class="col-start-1 row-start-1 font-bold sm:px-5 sm:py-3">{{ $period->label() }}</td>
                        <td class="col-start-2 row-start-1 sm:px-3 sm:py-3">
                            <x-pill :tone="$period->isClosed() ? 'neutral' : 'positive'" :icon="$period->isClosed() ? 'lock' : 'check'">{{ $period->status->label() }}</x-pill>
                        </td>
                        <td @class(['col-span-3 row-start-2 text-xs text-ink-secondary sm:px-3 sm:py-3 sm:text-sm', 'max-sm:hidden' => $period->closer === null])><span class="sm:hidden">{{ __('ledger_ui.closed_by') }}</span> {{ $period->closer?->name ?? '—' }}</td>
                        <td class="col-start-3 row-start-1 text-end sm:px-5 sm:py-3">
                            @can('change', $period)
                                @if ($period->isClosed())
                                    <x-button variant="secondary" size="sm" wire:click="reopen({{ $period->id }})">{{ __('ledger_ui.reopen') }}</x-button>
                                @else
                                    <x-button variant="secondary" size="sm" wire:click="close({{ $period->id }})" wire:confirm="{{ __('ledger_ui.close_confirm', ['period' => $period->label()]) }}">{{ __('ledger_ui.close') }}</x-button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>
    </x-card>
</div>
