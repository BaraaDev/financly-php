@php
    use App\Support\Money\MoneyFormatter;
@endphp

<div class="flex flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-col gap-1">
            <h1 class="text-[30px] font-light">{{ __('accounts.title') }}</h1>
            <span class="text-[15px] text-ink-secondary">{{ __('accounts.subtitle') }}</span>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('create', \App\Models\Transaction::class)
                <x-button variant="secondary" x-on:click="$dispatch('open-transaction-form', { kind: 'transfer' })">{{ __('accounts.transfer') }}</x-button>
            @endcan
            @can('create', \App\Models\MoneyAccount::class)
                <x-button wire:click="create">+ {{ __('accounts.add') }}</x-button>
            @endcan
        </div>
    </div>

    @error('account')
        <x-alert tone="danger">{{ $message }}</x-alert>
    @enderror

    <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <div class="flex min-w-0 flex-col gap-4">
            @unless ($archived)
                <div class="flex flex-wrap items-end justify-between gap-3 grad-meadow rounded-card px-6 py-6 sm:px-8">
                    <div class="flex flex-col gap-1">
                        <span class="text-sm opacity-80">{{ __('accounts.available_all') }}</span>
                        <span class="flex items-baseline gap-2">
                            <span class="tabular dot-matrix text-[40px] leading-tight" dir="ltr">{{ MoneyFormatter::wholeSigned($this->available['value']) }}</span>
                            <span class="text-lg opacity-80">{{ MoneyFormatter::currencyLabel($workspace->base_currency) }}</span>
                        </span>
                    </div>
                    @if ($this->available['excluded']->isNotEmpty())
                        <p class="max-w-sm text-sm opacity-80">
                            {{ __('accounts.excludes_missing_rate', ['names' => $this->available['excluded']->map(fn ($balance) => $balance->account->name)->implode('، ')]) }}
                        </p>
                    @endif
                </div>
            @endunless

            @forelse ($groups as $group => $balances)
                <section wire:key="group-{{ $group }}" class="flex flex-col gap-3">
                    <h2 class="px-1 text-sm text-ink-secondary">{{ __('accounts.groups.'.$group) }}</h2>
                    @foreach ($balances as $balance)
                        <x-account-row
                            wire:key="account-{{ $balance->account->ulid }}"
                            :balance="$balance"
                            :href="route('accounts.index', ['workspace' => $workspace, 'account' => $balance->account->ulid, 'archived' => $archived ?: null])"
                            :selected="$account === $balance->account->ulid"
                        />
                    @endforeach
                </section>
            @empty
                <x-card>
                    <x-empty-state :title="__('accounts.empty_title')" icon="M3 6h18v12H3zM3 10h18M16 15h2">
                        {{ __('accounts.empty_text') }}
                        @can('create', \App\Models\MoneyAccount::class)
                            <x-slot:action><x-button wire:click="create">{{ __('accounts.add') }}</x-button></x-slot:action>
                        @endcan
                    </x-empty-state>
                </x-card>
            @endforelse

            <label class="flex items-center gap-2 px-1 text-sm text-ink-secondary">
                <input type="checkbox" wire:model.live="archived" class="accent-brand"> {{ __('accounts.show_archived') }}
            </label>
        </div>

        @if ($this->selected)
            @php($selected = $this->selected)
            <x-card class="flex flex-col gap-5" wire:key="panel-{{ $selected->account->ulid }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex flex-col gap-1">
                        <h2 class="text-xl">{{ $selected->account->name }}</h2>
                        <span class="text-sm text-ink-secondary">{{ __('accounts.current_balance') }}</span>
                    </div>
                    @if (Route::has('transactions.index'))
                        <a href="{{ route('transactions.index', ['workspace' => $workspace, 'account' => $selected->account->ulid]) }}" wire:navigate.hover class="text-sm font-bold text-positive">{{ __('accounts.all_movements') }}</a>
                    @endif
                </div>

                <span @class(['tabular dot-matrix text-[34px] leading-none', 'text-danger' => $selected->balance->isNegative() && ! $selected->account->kind->isLiability()]) dir="ltr">
                    {{ $selected->isForeign() ? MoneyFormatter::currencyLabel($selected->account->currency).' ' : '' }}{{ MoneyFormatter::signed($selected->balance) }}
                </span>

                @php($weeks = $this->weeklyBalances)
                @php($peak = max(1, ...array_map(fn ($point) => abs($point['balance']->getMinorAmount()->toInt()), $weeks)))
                <figure class="flex flex-col gap-2">
                    <div class="flex h-32 items-end gap-2" aria-hidden="true">
                        @foreach ($weeks as $index => $point)
                            <div
                                wire:key="week-{{ $index }}"
                                title="{{ __('accounts.week_ending', ['date' => $point['ends_on']->locale(app()->getLocale())->translatedFormat('j F')]) }}: {{ MoneyFormatter::signed($point['balance']) }}"
                                @class(['flex-1 rounded-t-xl', 'bg-brand' => $loop->last, 'bg-line-strong' => ! $loop->last])
                                style="height: {{ max(4, round(abs($point['balance']->getMinorAmount()->toInt()) / $peak * 100)) }}%"
                            ></div>
                        @endforeach
                    </div>
                    <figcaption class="text-sm text-ink-secondary">{{ __('accounts.weekly_chart') }}</figcaption>
                    <div class="sr-only"><table>
                        <caption>{{ __('accounts.weekly_chart') }}</caption>
                        @foreach ($weeks as $point)
                            <tr><th scope="row">{{ $point['ends_on']->toDateString() }}</th><td>{{ MoneyFormatter::signed($point['balance']) }} {{ $selected->account->currency }}</td></tr>
                        @endforeach
                    </table></div>
                </figure>

                <ul class="flex flex-col">
                    @forelse ($this->recentTransactions as $transaction)
                        @php($incoming = $transaction->kind->value === 'income' || ($transaction->kind->value === 'transfer' && $transaction->to_money_account_id === $selected->account->id))
                        @php($amount = $transaction->to_money_account_id === $selected->account->id ? $transaction->to_amount : $transaction->amount)
                        <li wire:key="movement-{{ $transaction->id }}" class="flex items-center justify-between gap-3 border-b border-subtle py-2.5 last:border-b-0">
                            <span class="truncate text-sm text-ink">{{ $transaction->description }}</span>
                            <span @class(['tabular text-sm font-bold', 'text-positive' => $incoming && $transaction->kind->value === 'income']) dir="ltr">
                                {{ $incoming ? ($transaction->kind->value === 'income' ? '+' : '') : '−' }}{{ MoneyFormatter::number($amount) }}
                            </span>
                        </li>
                    @empty
                        <li class="text-sm text-ink-muted">{{ __('accounts.no_movements') }}</li>
                    @endforelse
                </ul>

                <div class="flex flex-wrap gap-2">
                    @can('update', $selected->account)
                        <x-button variant="secondary" wire:click="edit('{{ $selected->account->ulid }}')">{{ __('accounts.edit') }}</x-button>
                    @endcan
                    @can('archive', $selected->account)
                        @if ($selected->account->isArchived())
                            <x-button variant="secondary" wire:click="restore('{{ $selected->account->ulid }}')">{{ __('accounts.restore') }}</x-button>
                        @else
                            <x-button variant="secondary" wire:click="confirmArchive('{{ $selected->account->ulid }}')">{{ __('accounts.archive') }}</x-button>
                        @endif
                    @endcan
                    @if ($selected->lastActivityOn === null)
                        @can('delete', $selected->account)
                            <x-button variant="ghost" wire:click="delete('{{ $selected->account->ulid }}')">{{ __('accounts.delete') }}</x-button>
                        @endcan
                    @endif
                </div>
                <p class="text-sm text-ink-secondary">{{ __('accounts.archive_note') }}</p>
            </x-card>
        @endif
    </div>

    @can('accounts.delete')
    @php($archivingBalance = $archiving ? $this->balances->first(fn ($balance) => $balance->account->ulid === $archiving) : null)
    <x-dialog name="archive-account" :title="__('accounts.archive_title', ['name' => $archivingBalance?->account->name])">
        @if ($archivingBalance)
            <p class="text-sm leading-relaxed text-ink-body">
                @if ($archivingBalance->balance->isZero())
                    {{ __('accounts.archive_text_zero') }}
                @else
                    {{ __('accounts.archive_text', ['balance' => MoneyFormatter::signed($archivingBalance->balance).' '.MoneyFormatter::currencyLabel($archivingBalance->account->currency)]) }}
                @endif
            </p>
        @endif
        <div class="flex justify-end gap-2">
            <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('accounts.cancel') }}</x-button>
            <x-button variant="danger" wire:click="archive">{{ __('accounts.archive') }}</x-button>
        </div>
    </x-dialog>
    @endcan

    @canany(['accounts.add', 'accounts.edit'])
        <livewire:accounts.form :workspace="$workspace" />
    @endcanany
</div>
