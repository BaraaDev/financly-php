@php
    use App\Support\Money\MoneyFormatter;

    $locale = app()->getLocale();
    $figures = $this->figures;
    $month = $this->selectedMonth->locale($locale);
    $previousMonth = $month->subMonth()->locale($locale);
    $base = $figures['base_currency'];
    $baseLabel = MoneyFormatter::currencyLabel($base);
    $user = auth()->user();
    $canAccounts = $user->can('accounts.view');
    $canTransactions = $user->can('transactions.view');
    $hour = now(config('financly.timezone'))->hour;
    $arrow = fn (?int $percent): string => $percent === null ? '' : ($percent >= 0 ? '▲' : '▼').' '.abs($percent).'%';
    $hasAside = $this->debts || $canAccounts;
    $toolClass = 'h-11 rounded-full border border-line bg-raised text-sm text-ink-body';
    // Sections rise in one after another on first paint and dim while another month loads.
    $section = 'transition-opacity duration-300 motion-safe:animate-rise';
    $cardLink = 'flex h-8 shrink-0 items-center rounded-full bg-raised px-3.5 text-xs font-bold text-ink transition-colors hover:bg-subtle';
@endphp

{{-- Main column with the figures and charts; debts and accounts sit in a side panel on wide screens. --}}
<div>
<div @class(['grid items-start gap-6', '2xl:grid-cols-[minmax(0,1fr)_380px]' => $hasAside])>
    <div class="flex min-w-0 flex-col gap-5 sm:gap-6">
        {{-- On phones and tablets the greeting comes first and the tools sit under it. --}}
        <div class="flex flex-col-reverse gap-4 lg:flex-col lg:gap-6">
        <div class="flex flex-wrap items-center gap-2.5">
            @if (Route::has('transactions.index') && $canTransactions)
                <form action="{{ route('transactions.index', $workspace) }}" method="GET" class="{{ $toolClass }} hidden min-w-[240px] flex-1 items-center gap-2 px-4 sm:flex">
                    <svg class="size-[18px] text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                    <label for="dashboard-search" class="sr-only">{{ __('dashboard.search') }}</label>
                    <input id="dashboard-search" type="search" name="q" placeholder="{{ __('dashboard.search') }}" class="min-w-0 flex-1 border-0 bg-transparent text-sm outline-none placeholder:text-ink-muted">
                </form>
                {{-- On phones the search is one tap away, on the transactions page. --}}
                <a href="{{ route('transactions.index', $workspace) }}" wire:navigate.hover aria-label="{{ __('dashboard.search') }}" class="{{ $toolClass }} flex w-11 items-center justify-center sm:hidden">
                    <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
                </a>
            @endif
            <label for="dashboard-month" class="sr-only">{{ __('transactions.columns.date') }}</label>
            <x-select id="dashboard-month" wire:model.live="month" size="md" class="max-sm:order-first max-sm:me-auto">
                @foreach ($this->months as $option)
                    <option value="{{ $option->format('Y-m') }}">{{ $option->locale($locale)->translatedFormat('F Y') }}</option>
                @endforeach
            </x-select>
            <button type="button" disabled title="{{ __('dashboard.notifications') }}" aria-label="{{ __('dashboard.notifications') }}" class="{{ $toolClass }} flex w-11 items-center justify-center disabled:opacity-60">
                <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 16V11a6 6 0 0 1 12 0v5l2 2H4zM10 20a2 2 0 0 0 4 0"/></svg>
            </button>
            @can('create', \App\Models\Transaction::class)
                <x-button x-on:click="$dispatch('open-transaction-form')" class="max-lg:hidden">+ {{ __('transactions.new') }}</x-button>
            @endcan
        </div>

        <div class="flex flex-col gap-2 motion-safe:animate-rise">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1 class="text-[26px] leading-tight font-light sm:text-[32px]">{{ __($hour < 12 ? 'dashboard.greeting_morning' : 'dashboard.greeting_evening', ['name' => \Illuminate\Support\Str::before($user->name, ' ')]) }}</h1>
                <x-pill class="h-7 bg-raised px-3 font-normal">{{ __('dashboard.summary_of', ['month' => $month->translatedFormat('F')]) }}</x-pill>
            </div>
            <span class="text-xs text-ink-muted">{{ __('dashboard.currency_note', ['currency' => \App\Support\Money\MoneyFormatter::currency($base)?->name() ?? $base]) }}</span>
        </div>
        </div>

        @if ($this->pendingApplePay > 0)
            <x-alert tone="warning">
                {{ trans_choice('apple_pay.pending_notice', $this->pendingApplePay, ['count' => $this->pendingApplePay]) }}
                <a href="{{ route('apple-pay.setup', $workspace) }}" wire:navigate.hover class="font-bold underline">{{ __('apple_pay.review') }}</a>
            </x-alert>
        @endif

        @if ($canAccounts && ! $figures['has_accounts'])
            <x-card>
                <x-empty-state :title="__('dashboard.empty_title')" icon="M3 6h18v12H3zM3 10h18M16 15h2">
                    {{ __('dashboard.empty_text') }}
                    @can('create', \App\Models\MoneyAccount::class)
                        <x-slot:action>
                            @if ($workspace->isOwnedBy($user) && ! $workspace->hasLedgerEntries())
                                <x-button :href="route('onboarding.first-account', $workspace)" wire:navigate.hover>{{ __('dashboard.add_account') }}</x-button>
                            @else
                                <x-button x-on:click="$dispatch('open-account-form')">{{ __('dashboard.add_account') }}</x-button>
                            @endif
                        </x-slot:action>
                    @endcan
                </x-empty-state>
            </x-card>
        @endif

        {{-- The four headline figures sit straight on the page as dot-matrix numerals. --}}
        @if ($canAccounts || $canTransactions)
            <div class="{{ $section }} grid grid-cols-2 gap-3 [animation-delay:60ms] sm:gap-6 sm:px-1 xl:grid-cols-4" wire:loading.class="opacity-50" wire:target="month">
                @if ($canAccounts)
                    <x-stat-card variant="flat" chip="accent" :label="__('dashboard.net_worth')" :value="MoneyFormatter::wholeSigned($figures['net_worth']['value'])" :suffix="$baseLabel">
                        <x-slot:footer>
                            <span @class(['font-bold', 'text-positive' => ! $figures['net_worth']['change_this_month']->isNegative(), 'text-danger' => $figures['net_worth']['change_this_month']->isNegative()]) dir="ltr">{{ MoneyFormatter::wholeSigned($figures['net_worth']['change_this_month'], true) }}</span>
                            {{ $figures['net_worth']['change_this_month']->isNegative() ? '▼' : '▲' }} {{ __('dashboard.this_month') }}
                        </x-slot:footer>
                    </x-stat-card>
                    <x-stat-card variant="flat" :label="__('dashboard.available')" :value="MoneyFormatter::wholeSigned($figures['available']['value'])" :suffix="$baseLabel">
                        <x-slot:footer>
                            {{ __('dashboard.available_detail', ['accounts' => $figures['available']['accounts'], 'currencies' => $figures['available']['currencies']]) }}
                            @if ($figures['available']['excluded']->isNotEmpty())
                                <span class="block text-warning">{{ __('dashboard.rate_missing_note', ['names' => $figures['available']['excluded']->map(fn ($balance) => $balance->account->name)->implode('، ')]) }}</span>
                            @endif
                        </x-slot:footer>
                    </x-stat-card>
                @endif
                @if ($canTransactions)
                    <x-stat-card variant="flat" chip="positive" :label="__('dashboard.month_income')" :value="MoneyFormatter::wholeSigned($figures['income']['value'], true)" tone="positive" :suffix="$baseLabel">
                        @if ($figures['income']['change_percent'] !== null)
                            <x-slot:footer><span dir="ltr">{{ $arrow($figures['income']['change_percent']) }}</span> {{ __('dashboard.vs_month', ['month' => $previousMonth->translatedFormat('F')]) }}</x-slot:footer>
                        @endif
                    </x-stat-card>
                    <x-stat-card variant="flat" chip="danger" :label="__('dashboard.month_expenses')" :value="MoneyFormatter::wholeSigned($figures['expenses']['value']->negated())" :suffix="$baseLabel">
                        @if ($figures['expenses']['change_percent'] !== null)
                            <x-slot:footer><span @class(['text-warning' => $figures['expenses']['change_percent'] > 0])><span dir="ltr">{{ $arrow($figures['expenses']['change_percent']) }}</span> {{ __('dashboard.vs_month', ['month' => $previousMonth->translatedFormat('F')]) }}</span></x-slot:footer>
                        @endif
                    </x-stat-card>
                @endif
            </div>
        @endif

        @if ($canTransactions)
            @php
                $monthNet = $figures['month_net'];
                $savingsRate = $figures['savings_rate_percent'];
                $savedShare = max(0, min(100, (int) $savingsRate));
                $columns = [2, 3, 2, 4, 3, 5, 4, 6, 5, 7, 8, 7, 5, 6, 4, 5, 3, 4, 2, 3, 2];
            @endphp
            <div class="{{ $section }} grid gap-5 [animation-delay:120ms] lg:grid-cols-[minmax(0,1fr)_minmax(0,1.8fr)]" wire:loading.class="opacity-50" wire:target="month">
                {{-- The month's net: green when money was saved, dusk when the month closed in the red. --}}
                <div @class(['flex min-h-[230px] min-w-0 flex-col justify-between gap-6 rounded-card p-6 sm:min-h-[280px]', 'grad-meadow' => ! $monthNet->isNegative(), 'grad-dusk' => $monthNet->isNegative()])>
                    <span class="text-sm">{{ __('dashboard.month_net', ['month' => $month->translatedFormat('F')]) }}</span>
                    <div class="flex flex-col items-center gap-2.5 text-center">
                        <span class="tabular dot-matrix text-[44px] leading-none" dir="ltr" x-data x-init="window.countUp?.($el)">{{ MoneyFormatter::wholeSigned($monthNet, true) }}</span>
                        <span class="text-sm opacity-85">{{ __('dashboard.savings_rate') }} · <span class="tabular font-bold" dir="ltr">{{ $savingsRate !== null ? $savingsRate.'%' : '—' }}</span></span>
                    </div>
                    {{-- Dotted columns: the share lit up is the savings rate. --}}
                    <div class="flex h-12 items-end justify-center gap-[5px]" dir="ltr" aria-hidden="true">
                        @foreach ($columns as $index => $dots)
                            <span @class(['dot-fill w-1.5', 'opacity-25' => ($index + 1) / count($columns) * 100 > $savedShare]) style="height: {{ $dots * 6 }}px"></span>
                        @endforeach
                    </div>
                </div>

                @include('livewire.dashboard.chart', ['figures' => $figures, 'baseLabel' => $baseLabel, 'month' => $month])
            </div>

            <div class="{{ $section }} grid items-start gap-5 [animation-delay:180ms] md:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]" wire:loading.class="opacity-50" wire:target="month">
                <x-card class="flex flex-col gap-4">
                    <div class="flex flex-col gap-0.5">
                        <h2 class="text-lg">{{ __('dashboard.top_categories', ['month' => $month->translatedFormat('F')]) }}</h2>
                        <span class="text-sm text-ink-muted">{{ __('dashboard.top_categories_subtitle') }}</span>
                    </div>
                    @php($topValue = max(1, ...array_map(fn ($row) => $row['value']->getMinorAmount()->toInt(), $figures['top_categories'] ?: [['value' => \Brick\Money\Money::ofMinor(1, $base)]])))
                    @forelse ($figures['top_categories'] as $row)
                        <x-bar-meter
                            wire:key="top-{{ $row['category']->ulid }}"
                            :label="$row['category']->name()"
                            :value="MoneyFormatter::whole($row['value'])"
                            :percent="round($row['value']->getMinorAmount()->toInt() / $topValue * 100)"
                        />
                    @empty
                        <p class="text-sm text-ink-muted">{{ __('dashboard.no_spending') }}</p>
                    @endforelse
                </x-card>

                <div class="grad-rose flex min-h-[200px] min-w-0 flex-col gap-3 rounded-card p-6">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-lg">{{ __('dashboard.budget') }}</h2>
                        <span class="flex h-6 items-center rounded-full bg-white/25 px-2.5 text-xs font-bold">{{ __('dashboard.coming_soon_card') }}</span>
                    </div>
                    <p class="text-sm leading-relaxed">{{ __('dashboard.coming_soon_text', ['feature' => __('dashboard.budget')]) }}</p>
                    <p class="text-sm leading-relaxed">{{ __('dashboard.coming_soon_text', ['feature' => __('dashboard.goal')]) }}</p>
                </div>
            </div>
        @else
            <x-card class="flex flex-col gap-3">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg">{{ __('dashboard.budget') }}</h2>
                    <x-pill>{{ __('dashboard.coming_soon_card') }}</x-pill>
                </div>
                <p class="text-sm text-ink-secondary">{{ __('dashboard.coming_soon_text', ['feature' => __('dashboard.budget')]) }}</p>
                <p class="text-sm text-ink-secondary">{{ __('dashboard.coming_soon_text', ['feature' => __('dashboard.goal')]) }}</p>
            </x-card>
        @endif

        @if ($canTransactions)
            @if (class_exists(\App\Livewire\Recurring\Panel::class))
                <livewire:recurring.panel :workspace="$workspace" waiting-only />
            @endif

            @php($latest = $figures['latest_transactions']->when($latestKind !== '', fn ($rows) => $rows->filter(fn ($row) => $row->kind->value === $latestKind))->take(5))
            {{-- The rows also dim while one of the filter chips in this card is loading. --}}
            <x-card padding="p-0" class="{{ $section }} overflow-hidden [animation-delay:240ms] [&:has([data-loading])_[data-latest]]:opacity-50" wire:loading.class="opacity-50" wire:target="month">
                <div class="flex flex-wrap items-center justify-between gap-3 px-6 pt-5 pb-3">
                    <h2 class="text-lg">{{ __('dashboard.latest') }}</h2>
                    {{-- On phones the chips stay on one line and scroll sideways, out to the card's edges. --}}
                    <div class="-mx-6 flex w-[calc(100%+3rem)] gap-2 overflow-x-auto px-6 [scrollbar-width:none] sm:mx-0 sm:w-auto sm:flex-wrap sm:overflow-visible sm:px-0">
                        <x-filter-chip :active="$latestKind === ''" wire:click="$set('latestKind', '')">{{ __('transactions.chips.all') }}</x-filter-chip>
                        <x-filter-chip :active="$latestKind === 'income'" wire:click="$set('latestKind', 'income')">{{ __('transactions.chips.income') }}</x-filter-chip>
                        <x-filter-chip :active="$latestKind === 'expense'" wire:click="$set('latestKind', 'expense')">{{ __('transactions.chips.expense') }}</x-filter-chip>
                        <x-filter-chip :active="$latestKind === 'transfer'" wire:click="$set('latestKind', 'transfer')">{{ __('transactions.chips.transfer') }}</x-filter-chip>
                    </div>
                </div>
                @if ($latest->isEmpty())
                    <p class="px-6 pb-5 text-sm text-ink-muted">{{ __('dashboard.no_transactions') }}</p>
                @else
                    {{-- A table from the sm breakpoint up; on phones each row stacks as description and amount over category, account and date. --}}
                    <div data-latest class="transition-opacity duration-300 sm:overflow-x-auto">
                        <table class="block w-full border-collapse text-sm sm:table sm:min-w-[640px]">
                            <thead class="hidden sm:table-header-group">
                                <tr class="text-xs font-bold text-ink-muted">
                                    <th class="border-b border-line px-6 py-3 text-start">{{ __('transactions.columns.description') }}</th>
                                    <th class="border-b border-line px-3 py-3 text-start">{{ __('transactions.columns.category') }}</th>
                                    <th class="border-b border-line px-3 py-3 text-start">{{ __('transactions.columns.account') }}</th>
                                    <th class="border-b border-line px-3 py-3 text-start">{{ __('transactions.columns.date') }}</th>
                                    <th class="border-b border-line px-6 py-3 text-end">{{ __('transactions.columns.amount') }}</th>
                                </tr>
                            </thead>
                            <tbody class="block sm:table-row-group">
                                @foreach ($latest as $transaction)
                                    @php($sign = ['income' => '+', 'expense' => '−'][$transaction->kind->value] ?? '')
                                    <tr wire:key="latest-{{ $transaction->ulid }}" class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-2 gap-y-1 border-t border-subtle px-6 py-3 sm:table-row">
                                        <td class="col-span-2 col-start-1 row-start-1 min-w-0 sm:max-w-[280px] sm:px-6 sm:py-3.5">
                                            <a href="{{ route('transactions.show', [$workspace, $transaction]) }}" wire:navigate.hover class="block truncate font-bold text-ink">{{ $transaction->description }}</a>
                                        </td>
                                        <td class="col-start-1 row-start-2 text-xs sm:px-3 sm:py-3.5 sm:text-sm">
                                            @if ($transaction->isTransfer())
                                                <x-pill>{{ __('transactions.transfer_pill') }}</x-pill>
                                            @else
                                                {{ $transaction->category?->name() }}
                                            @endif
                                        </td>
                                        <td class="col-start-2 row-start-2 min-w-0 text-xs text-ink-muted max-sm:truncate sm:px-3 sm:py-3.5 sm:text-sm sm:text-ink-body">
                                            {{ $transaction->moneyAccount->name }}@if ($transaction->isTransfer()) {{ $locale === 'ar' ? '←' : '→' }} {{ $transaction->toMoneyAccount?->name }}@endif
                                        </td>
                                        <td class="col-start-3 row-start-2 text-end text-xs text-ink-muted sm:px-3 sm:py-3.5 sm:text-start sm:text-sm sm:text-ink-body">{{ $transaction->occurred_on->locale($locale)->translatedFormat('j F') }}</td>
                                        <td class="col-start-3 row-start-1 text-end sm:px-6 sm:py-3.5">
                                            <span @class(['tabular font-bold', 'text-positive' => $transaction->kind->value === 'income']) dir="ltr">{{ $sign }}{{ $transaction->currency !== $base ? MoneyFormatter::currencyLabel($transaction->currency).' ' : '' }}{{ MoneyFormatter::number($transaction->amount) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif
    </div>

    @if ($hasAside)
        <aside class="{{ $section }} grid min-w-0 items-start gap-5 [animation-delay:150ms] lg:grid-cols-2 2xl:grid-cols-1" wire:loading.class="opacity-50" wire:target="month">
            @if ($this->debts)
                @include('livewire.dashboard.debts', ['debts' => $this->debts, 'workspace' => $workspace, 'cardLink' => $cardLink])
            @endif

            @if ($canAccounts)
                <x-card class="flex flex-col gap-1">
                    <div class="flex items-center justify-between gap-3 pb-2">
                        <h2 class="text-lg">{{ __('dashboard.accounts') }}</h2>
                        @if (Route::has('accounts.index'))
                            <a href="{{ route('accounts.index', $workspace) }}" wire:navigate.hover class="{{ $cardLink }}">{{ __('dashboard.manage') }}</a>
                        @endif
                    </div>
                    @forelse ($figures['accounts']->filter(fn ($balance) => $balance->countsAsAvailable()) as $balance)
                        <x-account-row wire:key="dashboard-account-{{ $balance->account->ulid }}" :balance="$balance" variant="compact" />
                    @empty
                        <p class="text-sm text-ink-muted">{{ __('accounts.empty_text') }}</p>
                    @endforelse
                </x-card>
            @endif
        </aside>
    @endif
</div>

    @canany(['accounts.add', 'accounts.edit'])
        <livewire:accounts.form :workspace="$workspace" />
    @endcanany
</div>
