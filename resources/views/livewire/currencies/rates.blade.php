<div class="flex flex-col gap-5">
    <div class="flex flex-col gap-1">
        <h1 class="text-[30px] font-light">{{ __('nav.exchange_rates') }}</h1>
        <span class="text-[15px] text-ink-secondary">{{ __('currencies.subtitle', ['currency' => $workspace->base_currency]) }}</span>
        <span class="text-sm text-ink-secondary">
            {{ $this->lastSync ? __('currencies.last_sync', ['time' => $this->lastSync->created_at->timezone(config('financly.timezone'))->locale(app()->getLocale())->translatedFormat('j F Y، H:i')]) : __('currencies.never_synced') }}
            · <a href="https://www.exchangerate-api.com" target="_blank" rel="noopener" class="font-bold text-positive" dir="ltr">{{ __('currencies.attribution') }}</a>
        </span>
    </div>

    @can('create', \App\Models\ExchangeRate::class)
        <x-card>
            <form wire:submit="save" class="grid gap-4 sm:grid-cols-5 sm:items-end">
                <x-select :label="__('currencies.from')" name="from_currency" wire:model="from_currency">
                    @foreach ($this->currencies as $currency)
                        <option value="{{ $currency->code }}">{{ $currency->code }} · {{ $currency->name() }}</option>
                    @endforeach
                </x-select>
                <x-select :label="__('currencies.to')" name="to_currency" wire:model="to_currency">
                    @foreach ($this->currencies as $currency)
                        <option value="{{ $currency->code }}">{{ $currency->code }} · {{ $currency->name() }}</option>
                    @endforeach
                </x-select>
                <x-input :label="__('currencies.rate')" name="rate" wire:model="rate" inputmode="decimal" dir="ltr" placeholder="48.50" />
                <x-input :label="__('currencies.date')" name="effective_on" type="date" wire:model="effective_on" />
                <x-button type="submit" class="h-12">{{ __('settings.save') }}</x-button>
            </form>
            <x-alert tone="info" class="mt-4">{{ __('currencies.frozen_note') }}</x-alert>
        </x-card>
    @endcan

    <x-card padding="p-0" class="overflow-hidden">
        @if ($this->rates->isEmpty())
            <x-empty-state :title="__('currencies.empty_title')" icon="M7 7h11l-3-3M17 17H6l3 3">{{ __('currencies.empty_text') }}</x-empty-state>
        @else
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('currencies.pair') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-end">{{ __('currencies.rate') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-start">{{ __('currencies.date') }}</th>
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('currencies.entered_by') }}</th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($this->rates as $rate)
                        <tr wire:key="rate-{{ $rate->id }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1 border-b border-subtle px-4 py-3 last:border-b-0 sm:table-row sm:p-0">
                            <td class="col-start-1 row-start-1 font-bold max-sm:justify-self-start sm:px-5 sm:py-3" dir="ltr">{{ $rate->from_currency }} → {{ $rate->to_currency }}</td>
                            <td class="tabular col-start-2 row-start-1 text-end max-sm:text-[15px] max-sm:font-bold sm:px-3 sm:py-3">{{ rtrim(rtrim($rate->rate, '0'), '.') }}</td>
                            <td class="col-start-1 row-start-2 text-xs text-ink-muted sm:px-3 sm:py-3 sm:text-sm sm:text-ink">{{ $rate->effective_on->translatedFormat('j F Y') }}</td>
                            <td class="col-start-2 row-start-2 text-end text-xs text-ink-secondary sm:px-5 sm:py-3 sm:text-start sm:text-sm">
                                @if ($rate->source === \App\Enums\RateSource::Automatic)
                                    <x-pill tone="info">{{ __('currencies.automatic') }}</x-pill>
                                @else
                                    {{ $rate->creator?->name ?? '—' }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            <div class="px-5 py-3">{{ $this->rates->links() }}</div>
        @endif
    </x-card>
</div>
