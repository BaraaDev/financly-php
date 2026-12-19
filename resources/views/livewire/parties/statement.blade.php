@php
    use App\Support\Money\MoneyFormatter;

    $date = fn ($value) => $value->locale(app()->getLocale())->translatedFormat('j F Y');
    $signed = fn ($money) => MoneyFormatter::signed($money);
@endphp

<div class="flex flex-col gap-5">
    <style>
        @media print {
            aside, header, nav[aria-label="breadcrumb"], [data-print-hide] { display: none !important; }
            main { padding: 0 !important; }
        }
    </style>

    <nav class="flex items-center gap-2 text-sm" aria-label="breadcrumb">
        <a href="{{ route('debts.index', $workspace) }}" wire:navigate.hover class="font-bold text-positive">{{ __('debts.show.breadcrumb') }}</a>
        <span class="text-ink-muted" aria-hidden="true">›</span>
        <span class="truncate text-ink-body">{{ $party->name }}</span>
    </nav>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('debts.statement.title', ['party' => $party->name]) }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ $workspace->name }}</span>
        </div>
        <div class="flex flex-wrap items-end gap-2" data-print-hide>
            <x-input name="from" id="statement-from" type="date" :label="__('debts.statement.from')" wire:model.live="from" />
            <x-input name="to" id="statement-to" type="date" :label="__('debts.statement.to')" wire:model.live="to" />
            <x-button variant="secondary" :href="route('parties.statement.export', array_filter(['workspace' => $workspace, 'party' => $party, 'from' => $from, 'to' => $to]))">{{ __('debts.statement.export') }}</x-button>
            <x-button variant="secondary" x-on:click="window.print()">{{ __('debts.statement.print') }}</x-button>
        </div>
    </div>

    @forelse ($this->statements as $statement)
        <x-card padding="p-0" class="overflow-hidden" wire:key="statement-{{ $statement['currency'] }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
                <h2 class="text-lg">{{ MoneyFormatter::currencyLabel($statement['currency']) }}</h2>
                <span class="text-sm text-ink-secondary">{{ __('debts.statement.opening') }} <span class="tabular font-bold text-ink" dir="ltr">{{ $signed($statement['opening']) }}</span></span>
            </div>
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.statement.columns.date') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.statement.columns.debt') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.statement.columns.description') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.statement.columns.debit') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.statement.columns.credit') }}</th>
                        <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.statement.columns.balance') }}</th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($statement['rows'] as $row)
                        <tr wire:key="row-{{ $statement['currency'] }}-{{ $loop->index }}" class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-baseline gap-x-2 gap-y-1 border-b border-subtle px-4 py-3 sm:table-row sm:p-0">
                            <td class="col-start-1 row-start-2 text-xs text-ink-muted sm:px-5 sm:py-3 sm:text-sm sm:text-ink">{{ $date($row['date']) }}</td>
                            <td class="col-start-2 row-start-2 min-w-0 truncate text-xs sm:px-3 sm:py-3 sm:text-sm">
                                @if ($row['debt'] && ! $row['debt']->trashed())
                                    <a href="{{ route('debts.show', [$workspace, $row['debt']]) }}" wire:navigate.hover class="font-bold text-positive">{{ $row['debt']->title }}</a>
                                @else
                                    {{ $row['debt']?->title }}
                                @endif
                            </td>
                            <td class="col-span-2 col-start-1 row-start-1 min-w-0 text-ink-body max-sm:font-bold sm:px-3 sm:py-3">{{ $row['description'] }}</td>
                            <td @class(['col-start-3 row-start-1 max-sm:text-end sm:px-3 sm:py-3 sm:rtl:text-left', 'max-sm:hidden' => ! $row['debit']])><span class="me-1.5 text-xs text-ink-muted sm:hidden">{{ __('debts.statement.columns.debit') }}</span><span class="tabular" dir="ltr">{{ $row['debit'] ? MoneyFormatter::number($row['debit']) : '' }}</span></td>
                            <td @class(['col-start-3 row-start-1 max-sm:text-end sm:px-3 sm:py-3 sm:rtl:text-left', 'max-sm:hidden' => ! $row['credit']])><span class="me-1.5 text-xs text-ink-muted sm:hidden">{{ __('debts.statement.columns.credit') }}</span><span class="tabular" dir="ltr">{{ $row['credit'] ? MoneyFormatter::number($row['credit']) : '' }}</span></td>
                            <td class="tabular col-start-3 row-start-2 font-bold max-sm:justify-self-end sm:px-5 sm:py-3" dir="ltr">{{ $signed($row['balance']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="block sm:table-footer-group">
                    <tr class="flex items-baseline justify-between gap-3 border-t-2 border-line px-4 py-3.5 font-bold sm:table-row sm:p-0">
                        <td class="sm:px-5 sm:py-4" colspan="5">{{ __('debts.statement.closing') }}</td>
                        <td class="tabular sm:px-5 sm:py-4" dir="ltr">{{ $signed($statement['closing']) }}</td>
                    </tr>
                </tfoot>
            </x-table>
        </x-card>
    @empty
        <x-card><x-empty-state :title="__('debts.statement.empty')" /></x-card>
    @endforelse

    <p class="text-sm text-ink-secondary">{{ __('debts.statement.sign_hint') }}</p>
</div>
