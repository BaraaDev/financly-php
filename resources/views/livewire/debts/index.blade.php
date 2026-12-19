@php
    use App\Support\Money\MoneyFormatter;

    $page = $this->debts;
    $summary = $this->summary;
    $counts = $this->counts;
    $label = fn ($money) => MoneyFormatter::number($money);
@endphp

<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('debts.title') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ __('debts.subtitle') }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-button variant="secondary" x-on:click="$dispatch('open-dialog', 'party-statement-picker')">{{ __('debts.party_statement') }}</x-button>
            @can('create', \App\Models\Debt::class)
                <x-button x-on:click="$dispatch('open-debt-form')">+ {{ __('debts.new') }}</x-button>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 max-sm:*:last:col-span-2 sm:gap-4 xl:grid-cols-5">
        <div class="flex min-w-0 flex-col gap-1.5 rounded-card border border-positive/25 bg-positive-bg px-4 py-4 sm:px-6 sm:py-5">
            <span class="text-sm font-bold text-positive">{{ __('debts.tiles.owed_to_me') }}</span>
            <span class="tabular dot-matrix text-[22px] sm:text-[28px] text-ink" dir="ltr" data-tile="owed_to_me">{{ MoneyFormatter::whole($summary['owed_to_me']) }}</span>
            <span class="text-xs text-ink-secondary sm:text-sm">{{ trans_choice('debts.tiles.parties_count', $summary['owed_to_me_parties'], ['count' => $summary['owed_to_me_parties']]) }}</span>
        </div>
        <div class="flex min-w-0 flex-col gap-1.5 rounded-card border border-warning/25 bg-warning-bg px-4 py-4 sm:px-6 sm:py-5">
            <span class="text-sm font-bold text-warning">{{ __('debts.tiles.i_owe') }}</span>
            <span class="tabular dot-matrix text-[22px] sm:text-[28px] text-ink" dir="ltr" data-tile="i_owe">{{ MoneyFormatter::whole($summary['i_owe']) }}</span>
            <span class="text-xs text-ink-secondary sm:text-sm">{{ trans_choice('debts.tiles.commitments_count', $summary['i_owe_debts'], ['count' => $summary['i_owe_debts']]) }}</span>
        </div>
        <div class="flex min-w-0 flex-col gap-1.5 rounded-card border border-line bg-surface px-4 py-4 sm:px-6 sm:py-5">
            <span class="text-sm text-ink-secondary">{{ __('debts.tiles.net') }}</span>
            <span class="tabular dot-matrix text-[22px] sm:text-[28px] text-ink" dir="ltr" data-tile="net">{{ MoneyFormatter::wholeSigned($summary['net']) }}</span>
            <span class="text-xs text-ink-secondary sm:text-sm">{{ $summary['net']->isNegative() ? __('debts.tiles.net_negative') : __('debts.tiles.net_positive') }}</span>
        </div>
        <div @class(['flex min-w-0 flex-col gap-1.5 rounded-card border bg-surface px-4 py-4 sm:px-6 sm:py-5', 'border-danger/40' => $summary['overdue']->isPositive(), 'border-line' => ! $summary['overdue']->isPositive()])>
            <span @class(['text-sm font-bold', 'text-danger' => $summary['overdue']->isPositive(), 'text-ink-secondary' => ! $summary['overdue']->isPositive()])>{{ __('debts.tiles.overdue') }}</span>
            <span class="tabular dot-matrix text-[22px] sm:text-[28px] text-ink" dir="ltr" data-tile="overdue">{{ MoneyFormatter::whole($summary['overdue']) }}</span>
            <span class="truncate text-xs text-ink-secondary sm:text-sm">
                @if (count($summary['overdue_parties']) === 1)
                    {{ __('debts.tiles.one_party', ['name' => $summary['overdue_parties'][0]]) }}
                @else
                    {{ trans_choice('debts.tiles.parties_count', count($summary['overdue_parties']), ['count' => count($summary['overdue_parties'])]) }}
                @endif
            </span>
        </div>
        <div class="flex min-w-0 flex-col gap-1.5 rounded-card border border-line bg-surface px-4 py-4 sm:px-6 sm:py-5">
            <span class="text-sm text-ink-secondary">{{ __('debts.tiles.due_30') }}</span>
            <span class="text-[15px] font-bold text-ink">
                {{ __('debts.tiles.due_for_me') }} <span class="tabular text-positive" dir="ltr">+{{ MoneyFormatter::whole($summary['due_soon_owed_to_me']) }}</span>
                · {{ __('debts.tiles.due_on_me') }} <span class="tabular" dir="ltr">−{{ MoneyFormatter::whole($summary['due_soon_i_owe']) }}</span>
            </span>
        </div>
    </div>

    @if ($summary['missing_rates'] !== [])
        <x-alert tone="warning">{{ __('debts.tiles.missing_rates', ['currencies' => implode('، ', $summary['missing_rates'])]) }}</x-alert>
    @endif

    <x-card padding="p-0" class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line p-4 sm:p-5">
            <div class="flex flex-wrap gap-2">
                <x-filter-chip :active="$status === ''" :count="$counts['all']" wire:click="setStatus('')">{{ __('debts.chips.all') }}</x-filter-chip>
                @foreach (\App\Livewire\Debts\Index::STATUSES as $chip)
                    <x-filter-chip :active="$status === $chip" :count="$counts[$chip]" wire:click="setStatus('{{ $chip }}')" wire:key="chip-{{ $chip }}">{{ __('debts.chips.'.$chip) }}</x-filter-chip>
                @endforeach
            </div>
            <div class="flex flex-wrap gap-2">
                <label for="debts-party" class="sr-only">{{ __('debts.columns.party') }}</label>
                <x-select id="debts-party" wire:model.live="party" size="md">
                    <option value="">{{ __('debts.all_parties') }}</option>
                    @foreach ($this->parties as $option)
                        <option wire:key="party-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->name }}</option>
                    @endforeach
                </x-select>
                <label for="debts-currency" class="sr-only">{{ __('debts.form.currency') }}</label>
                <x-select id="debts-currency" wire:model.live="currency" size="md">
                    <option value="">{{ __('debts.all_currencies') }}</option>
                    @foreach ($this->currencies as $code)
                        <option value="{{ $code }}">{{ MoneyFormatter::currencyLabel($code) }}</option>
                    @endforeach
                </x-select>
                <label for="debts-sort" class="sr-only">{{ __('debts.sort.label') }}</label>
                <x-select id="debts-sort" wire:model.live="sort" size="md">
                    @foreach (\App\Livewire\Debts\Index::SORTS as $option)
                        <option value="{{ $option }}">{{ __('debts.sort.label') }}: {{ __('debts.sort.'.$option) }}</option>
                    @endforeach
                </x-select>
            </div>
        </div>

        @if ($page->isEmpty())
            @if ($counts['all'] === 0 && $party === '' && $currency === '')
                <x-empty-state :title="__('debts.empty_title')" icon="M4 7h13l-3-3M20 17H7l3 3">
                    {{ __('debts.empty_text') }}
                    @can('create', \App\Models\Debt::class)
                        <x-slot:action><x-button x-on:click="$dispatch('open-debt-form')">{{ __('debts.new') }}</x-button></x-slot:action>
                    @endcan
                </x-empty-state>
            @else
                <x-empty-state :title="__('debts.no_results')" icon="M11 4a7 7 0 1 0 0 14a7 7 0 1 0 0-14zM20 20l-4-4" />
            @endif
        @else
            {{-- A table from the sm breakpoint up; on phones each debt is a block: who and how much is left, the next installment and the direction, the progress, then the status. --}}
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.columns.party') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.columns.direction') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.columns.principal') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.columns.remaining') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.columns.progress') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('debts.columns.next_installment') }}</th>
                        <th class="border-b border-line px-5 py-3 text-start">{{ __('debts.columns.status') }}</th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($page as $debt)
                        @php
                            $overdue = $debt->status() === \App\Enums\DebtStatus::Overdue;
                            $next = $debt->nextInstallment();
                            $progress = $debt->progressPercent();
                            $foreign = $debt->currency !== $workspace->base_currency ? MoneyFormatter::currencyLabel($debt->currency).' ' : '';
                        @endphp
                        <tr wire:key="debt-{{ $debt->ulid }}" @class(['group grid cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 border-b border-subtle px-4 py-3.5 last:border-b-0 sm:table-row sm:p-0', 'bg-danger-bg/50' => $overdue, 'hover:bg-raised/60' => ! $overdue])>
                            <td class="col-start-1 row-start-1 min-w-0 sm:px-5 sm:py-4">
                                <a href="{{ route('debts.show', [$workspace, $debt]) }}" wire:navigate.hover class="flex items-center gap-3">
                                    @include('livewire.debts.partials.avatar', ['debt' => $debt])
                                    <span class="flex min-w-0 flex-col">
                                        <span class="truncate text-[15px] font-bold text-ink">{{ $debt->party->name }}</span>
                                        <span class="truncate text-sm text-ink-secondary">@include('livewire.debts.partials.subtitle', ['debt' => $debt])</span>
                                    </span>
                                </a>
                            </td>
                            <td class="col-start-2 row-start-2 justify-self-end sm:px-3 sm:py-4">
                                <x-pill :tone="$debt->direction->isOwedToMe() ? 'positive' : 'warning'">{{ $debt->direction->label() }}</x-pill>
                            </td>
                            <td class="tabular px-3 py-4 text-ink-body max-sm:hidden" dir="ltr">{{ $foreign }}{{ MoneyFormatter::whole($debt->principal) }}</td>
                            <td class="tabular col-start-2 row-start-1 text-end text-[15px] font-bold text-ink sm:px-3 sm:py-4 sm:text-start sm:text-sm" dir="ltr">{{ $foreign }}{{ MoneyFormatter::whole($debt->remainingPrincipal()) }}</td>
                            <td class="col-span-2 row-start-3 sm:px-3 sm:py-4">
                                <div class="flex h-1.5 w-full overflow-hidden rounded-full bg-subtle sm:w-32" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100">
                                    <div @class(['rounded-full', 'bg-brand' => $debt->direction->isOwedToMe(), 'bg-warning' => ! $debt->direction->isOwedToMe()]) style="width: {{ $progress }}%"></div>
                                </div>
                            </td>
                            <td class="col-start-1 row-start-2 min-w-0 truncate text-xs text-ink-muted sm:px-3 sm:py-4 sm:text-sm sm:text-ink-body">
                                @if ($next)
                                    {{ $next->due_on->locale(app()->getLocale())->translatedFormat('j F') }} ·
                                    @if ($debt->installments->count() === 1)
                                        {{ __('debts.single_payment') }}
                                    @else
                                        <span class="tabular" dir="ltr">{{ MoneyFormatter::whole($next->remaining($debt->currency)) }}</span>
                                    @endif
                                @else
                                    {{ __('debts.no_next') }}
                                @endif
                            </td>
                            <td class="col-span-2 row-start-4 sm:px-5 sm:py-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @include('livewire.debts.partials.status-pill', ['debt' => $debt])
                                    @if ($debt->isFollowUpDue())
                                        <x-pill tone="info" icon="clock">{{ __('debts.follow_up_due') }}</x-pill>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-table>
            @if ($page->hasPages())
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-4">
                    <span class="text-sm text-ink-secondary">{{ __('debts.showing', ['count' => $page->count(), 'total' => $page->total()]) }}</span>
                    <div>{{ $page->links() }}</div>
                </div>
            @endif
        @endif
    </x-card>

    @if ($workspace->type !== \App\Enums\WorkspaceType::Business)
        <p class="text-sm text-ink-secondary">{{ __('debts.business_note') }}</p>
    @endif

    <x-dialog name="party-statement-picker" :title="__('debts.party_statement')">
        <x-select name="statementParty" :label="__('debts.statement.choose_party')" wire:model="statementParty">
            <option value="">—</option>
            @foreach ($this->parties as $option)
                <option wire:key="statement-party-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->name }}</option>
            @endforeach
        </x-select>
        <div class="flex gap-2">
            <x-button wire:click="openStatement">{{ __('debts.statement.open') }}</x-button>
            <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
        </div>
    </x-dialog>
</div>
