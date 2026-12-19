<div class="flex flex-col gap-5">
    @include('livewire.ledger._tabs', ['active' => 'entries'])

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('nav.ledger_entries') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ __('ledger_ui.entries_subtitle', ['currency' => $workspace->base_currency]) }}</span>
        </div>
        @can('create', \App\Models\JournalEntry::class)
            <x-button x-on:click="$dispatch('open-dialog', 'manual-entry')">+ {{ __('ledger_ui.manual_entry') }}</x-button>
        @endcan
    </div>

    @error('entry') <x-alert tone="danger">{{ $message }}</x-alert> @enderror

    <x-card padding="p-0" class="overflow-hidden">
        @if ($this->entries->isEmpty())
            <x-empty-state :title="__('ledger_ui.no_entries')" icon="M4 4h16v16H4zM4 9h16M10 9v11">{{ __('ledger_ui.no_entries_text') }}</x-empty-state>
        @else
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-2.5 text-start">{{ __('ledger_ui.number') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-start">{{ __('ledger_ui.description') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-start">{{ __('ledger_ui.kind') }}</th>
                        <th class="border-b border-line px-3 py-2.5 text-end">{{ __('ledger_ui.amount') }}</th>
                        <th class="border-b border-line px-5 py-2.5"><span class="sr-only">{{ __('members.actions') }}</span></th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($this->entries as $entry)
                        @php($total = \Brick\Money\Money::ofMinor($entry->lines->where('side', \App\Enums\Side::Debit)->sum('base_amount_minor'), $workspace->base_currency))
                        <tr wire:key="entry-{{ $entry->id }}" class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 border-b border-subtle px-4 py-3.5 align-top last:border-b-0 sm:table-row sm:p-0">
                            <td class="tabular col-start-1 row-start-1 font-bold sm:px-5 sm:py-3">{{ $entry->displayNumber() }}</td>
                            <td class="col-span-3 row-start-2 min-w-0 sm:px-3 sm:py-3">
                                <span class="flex flex-col gap-1">
                                    <span class="font-bold">{{ $entry->description }}</span>
                                    <span class="text-xs text-ink-muted">{{ $entry->posted_on->translatedFormat('j F Y') }} · {{ $entry->creator?->name }}</span>
                                    <span class="flex flex-col gap-0.5 pt-1 text-xs text-ink-secondary">
                                        @foreach ($entry->lines as $line)
                                            <span>{{ $line->side->label() }} · {{ $line->account->name() }} · <x-money :money="$line->amount" /></span>
                                        @endforeach
                                    </span>
                                </span>
                            </td>
                            <td class="col-start-2 row-start-1 sm:px-3 sm:py-3">
                                <x-pill :tone="$entry->kind === \App\Enums\EntryKind::Reversal ? 'warning' : 'neutral'">{{ $entry->kind->label() }}</x-pill>
                            </td>
                            <td class="col-start-3 row-start-1 text-end font-bold sm:px-3 sm:py-3"><x-money :money="$total" /></td>
                            <td class="col-span-3 row-start-3 max-sm:[&:not(:has(*))]:hidden sm:px-5 sm:py-3 sm:text-end">
                                @if ($entry->kind !== \App\Enums\EntryKind::Reversal && $entry->reversal === null)
                                    @can('reverse', $entry)
                                        <x-button variant="secondary" size="sm" wire:click="reverse({{ $entry->id }})" wire:confirm="{{ __('ledger_ui.reverse_confirm', ['number' => $entry->displayNumber()]) }}">{{ __('ledger_ui.reverse') }}</x-button>
                                    @endcan
                                @elseif ($entry->reversal !== null)
                                    <x-pill>{{ __('ledger_ui.reversed_by', ['number' => $entry->reversal->displayNumber()]) }}</x-pill>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            <div class="px-5 py-3">{{ $this->entries->links() }}</div>
        @endif
    </x-card>

    <x-dialog name="manual-entry" :title="__('ledger_ui.manual_entry')" class="sm:max-w-3xl">
        <form wire:submit="post" class="flex flex-col gap-4">
            <div class="grid gap-4 sm:grid-cols-3">
                <x-input :label="__('ledger_ui.date')" name="posted_on" type="date" wire:model="posted_on" />
                <div class="sm:col-span-2"><x-input :label="__('ledger_ui.description')" name="description" wire:model="description" /></div>
            </div>

            <div class="flex flex-col gap-2">
                @foreach ($lines as $index => $line)
                    <div wire:key="line-{{ $index }}" class="grid gap-2 rounded-xl border border-line p-3 sm:grid-cols-[1.6fr_0.8fr_1fr_0.8fr_1.2fr_auto] sm:items-end">
                        <x-select :label="__('ledger_ui.account')" name="lines.{{ $index }}.account_id" wire:model="lines.{{ $index }}.account_id">
                            <option value="">—</option>
                            @foreach ($this->accounts as $account)
                                <option value="{{ $account->id }}">{{ $account->code }} · {{ $account->name() }}</option>
                            @endforeach
                        </x-select>
                        <x-select :label="__('ledger_ui.side')" name="lines.{{ $index }}.side" wire:model="lines.{{ $index }}.side">
                            @foreach (\App\Enums\Side::cases() as $side)
                                <option value="{{ $side->value }}">{{ $side->label() }}</option>
                            @endforeach
                        </x-select>
                        <x-input :label="__('ledger_ui.amount')" name="lines.{{ $index }}.amount" wire:model="lines.{{ $index }}.amount" inputmode="decimal" dir="ltr" />
                        <x-select :label="__('ledger_ui.currency')" name="lines.{{ $index }}.currency" wire:model="lines.{{ $index }}.currency">
                            @foreach ($this->currencies as $currency)
                                <option value="{{ $currency->code }}">{{ $currency->code }}</option>
                            @endforeach
                        </x-select>
                        <x-select :label="__('ledger_ui.party')" name="lines.{{ $index }}.party_id" wire:model="lines.{{ $index }}.party_id">
                            <option value="">—</option>
                            @foreach ($this->parties as $party)
                                <option value="{{ $party->id }}">{{ $party->name }}</option>
                            @endforeach
                        </x-select>
                        <button type="button" wire:click="removeLine({{ $index }})" class="flex size-12 items-center justify-center rounded-full text-ink-muted hover:bg-raised" aria-label="{{ __('ledger_ui.remove_line') }}">×</button>
                    </div>
                @endforeach
                <button type="button" wire:click="addLine" class="self-start text-sm font-bold text-positive">+ {{ __('ledger_ui.add_line') }}</button>
            </div>

            @error('entry') <x-alert tone="danger">{{ $message }}</x-alert> @enderror

            <div class="flex justify-end gap-2">
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('members.cancel') }}</x-button>
                <x-button type="submit">{{ __('ledger_ui.post') }}</x-button>
            </div>
        </form>
    </x-dialog>
</div>
