@php
    use App\Support\Money\MoneyFormatter;

    $rtl = app()->getLocale() === 'ar';
    $page = $this->transactions;
    $days = $page->getCollection()->groupBy(fn ($transaction) => $transaction->occurred_on->toDateString());
@endphp

<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('transactions.title') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ __('transactions.subtitle', ['workspace' => $workspace->name]) }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-button variant="secondary" disabled title="{{ __('transactions.coming_soon') }}" class="max-sm:hidden">
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>
                {{ __('transactions.import') }}
            </x-button>
            @can('export', \App\Models\Transaction::class)
                <x-button variant="secondary" :href="route('transactions.export', ['workspace' => $workspace, ...$this->filters->toQuery()])">{{ __('transactions.export') }}</x-button>
            @endcan
            @can('create', \App\Models\Transaction::class)
                <x-button x-on:click="$dispatch('open-transaction-form')" class="max-lg:hidden">+ {{ __('transactions.new') }}</x-button>
            @endcan
        </div>
    </div>

    @if (class_exists(\App\Livewire\Recurring\Panel::class))
        <livewire:recurring.panel :workspace="$workspace" />
    @endif

    <x-card padding="p-4 sm:p-5" class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center gap-2.5">
            <div class="flex h-12 min-w-[240px] flex-[2] items-center gap-2 rounded-full border border-line bg-raised px-4">
                <svg class="size-[18px] text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                <label for="transactions-search" class="sr-only">{{ __('transactions.search') }}</label>
                <input id="transactions-search" type="search" wire:model.live.debounce.300ms="q" placeholder="{{ __('transactions.search') }}" class="min-w-0 flex-1 border-0 bg-transparent text-[15px] outline-none">
            </div>
            <label for="transactions-month" class="sr-only">{{ __('transactions.columns.date') }}</label>
            <x-select id="transactions-month" wire:model.live="month" size="md">
                @foreach ($this->months as $option)
                    <option value="{{ $option->format('Y-m') }}">{{ $option->locale(app()->getLocale())->translatedFormat('F Y') }}</option>
                @endforeach
            </x-select>
            <label for="transactions-account" class="sr-only">{{ __('transactions.account') }}</label>
            <x-select id="transactions-account" wire:model.live="account" size="md">
                <option value="">{{ __('transactions.all_accounts') }}</option>
                @foreach ($this->accounts as $option)
                    <option wire:key="account-option-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->name }}</option>
                @endforeach
            </x-select>
            <label for="transactions-category" class="sr-only">{{ __('transactions.category') }}</label>
            <x-select id="transactions-category" wire:model.live="category" size="md">
                <option value="">{{ __('transactions.all_categories') }}</option>
                @foreach ($this->categories as $option)
                    <option wire:key="category-option-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->parent ? $option->parent->name().' › ' : '' }}{{ $option->name() }}</option>
                @endforeach
            </x-select>
            <x-button variant="secondary" wire:click="$toggle('showAdvanced')" class="h-12">{{ __('transactions.advanced_filters') }}</x-button>
        </div>

        @if ($showAdvanced)
            <div class="flex flex-wrap items-center gap-2.5">
                <label for="transactions-party" class="sr-only">{{ __('transactions.party') }}</label>
                <x-select id="transactions-party" wire:model.live="party" size="md">
                    <option value="">{{ __('transactions.all_parties') }}</option>
                    @foreach ($this->parties as $option)
                        <option wire:key="party-option-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->name }}</option>
                    @endforeach
                </x-select>
                @if (Route::has('categories.index'))
                    <a href="{{ route('categories.index', $workspace) }}" wire:navigate.hover class="text-sm font-bold text-positive">{{ __('transactions.manage_categories') }}</a>
                @endif
            </div>
        @endif

        <div class="flex flex-wrap gap-2">
            <x-filter-chip :active="$kind === ''" :count="$this->counts['all']" wire:click="setKind('')">{{ __('transactions.chips.all') }}</x-filter-chip>
            <x-filter-chip :active="$kind === 'income'" :count="$this->counts['income']" wire:click="setKind('income')">{{ __('transactions.chips.income') }}</x-filter-chip>
            <x-filter-chip :active="$kind === 'expense'" :count="$this->counts['expense']" wire:click="setKind('expense')">{{ __('transactions.chips.expense') }}</x-filter-chip>
            <x-filter-chip :active="$kind === 'transfer'" :count="$this->counts['transfer']" wire:click="setKind('transfer')">{{ __('transactions.chips.transfer') }}</x-filter-chip>
            <x-filter-chip :active="$recurring" wire:click="$toggle('recurring')">{{ __('transactions.chips.recurring') }}</x-filter-chip>
            <x-filter-chip :active="$attachments" wire:click="$toggle('attachments')">{{ __('transactions.chips.attachments') }}</x-filter-chip>
        </div>
    </x-card>

    <div class="grid grid-cols-2 gap-4 xl:grid-cols-4">
        <x-stat-card :label="__('transactions.summary.income')" :value="MoneyFormatter::signed($this->summary['income'], true)" tone="positive" />
        <x-stat-card :label="__('transactions.summary.expenses')" :value="MoneyFormatter::signed($this->summary['expenses']->negated())" />
        <x-stat-card :label="__('transactions.summary.net')" :value="MoneyFormatter::signed($this->summary['net'], true)" :tone="$this->summary['net']->isNegative() ? 'danger' : 'positive'" />
        <x-stat-card :label="__('transactions.summary.transfers')" :value="MoneyFormatter::number($this->summary['transfers'])" tone="muted" />
    </div>

    <x-card padding="p-0" class="overflow-hidden">
        @if ($page->isEmpty())
            @if ($this->hasFilters())
                <x-empty-state :title="$q !== '' ? __('transactions.no_results', ['term' => $q]) : __('transactions.no_results_plain')" icon="M11 4a7 7 0 1 0 0 14a7 7 0 1 0 0-14zM20 20l-4-4">
                    @if ($q !== '')
                        {{ __('transactions.no_results_text', ['filters' => collect([$month ? \Carbon\CarbonImmutable::parse($month.'-01')->locale(app()->getLocale())->translatedFormat('F') : null, $account ? $this->accounts->firstWhere('ulid', $account)?->name : null])->filter()->implode('، ')]) }}
                    @endif
                    <x-slot:action><x-button variant="secondary" wire:click="clearFilters">{{ __('transactions.clear_filters') }}</x-button></x-slot:action>
                </x-empty-state>
            @else
                <x-empty-state :title="__('transactions.empty_title')" icon="M4 7h13l-3-3M20 17H7l3 3">
                    {{ __('transactions.empty_text') }}
                    @can('create', \App\Models\Transaction::class)
                        <x-slot:action><x-button x-on:click="$dispatch('open-transaction-form')">{{ __('transactions.new') }}</x-button></x-slot:action>
                    @endcan
                </x-empty-state>
            @endif
        @else
            {{-- A table from the sm breakpoint up; on phones each row is the icon, the description over its category and account, and the amount. --}}
            <x-table stacked>
                <thead class="max-sm:hidden">
                    <tr class="text-xs font-bold text-ink-muted">
                        <th class="border-b border-line px-5 py-3 text-start">{{ __('transactions.columns.description') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('transactions.columns.category') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('transactions.columns.account') }}</th>
                        <th class="border-b border-line px-3 py-3 text-start">{{ __('transactions.columns.party') }}</th>
                        <th class="border-b border-line px-5 py-3 text-end">{{ __('transactions.columns.amount') }}</th>
                    </tr>
                </thead>
                <tbody class="block sm:table-row-group">
                    @foreach ($days as $day => $transactions)
                        @php($date = \Carbon\CarbonImmutable::parse($day)->locale(app()->getLocale()))
                        @php($net = $this->dayNets[$day] ?? \Brick\Money\Money::zero($workspace->base_currency))
                        <tr wire:key="day-{{ $day }}" class="block bg-raised/60 sm:table-row">
                            <td colspan="5" class="block border-b border-line px-5 py-2.5 text-sm font-bold text-ink-body sm:table-cell">
                                {{ $date->translatedFormat('l j F') }} · {{ __('transactions.day_net', ['amount' => '']) }}<span class="tabular" dir="ltr">{{ MoneyFormatter::signed($net, true) }}</span>
                            </td>
                        </tr>
                        @foreach ($transactions as $transaction)
                            @include('livewire.transactions.partials.row', ['transaction' => $transaction])
                        @endforeach
                    @endforeach
                </tbody>
            </x-table>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-4">
                <span class="text-sm text-ink-secondary">{{ __('transactions.showing', ['count' => $page->count(), 'total' => $page->total()]) }}</span>
                <div>{{ $page->links() }}</div>
            </div>
        @endif
    </x-card>
</div>
