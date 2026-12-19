@php
    $canManage = auth()->user()->can('manage', \App\Models\LedgerAccount::class);
@endphp

{{-- The tree is folded and searched in the browser: a row lists its ancestors, and hides when one of them is closed. --}}
<div
    class="flex flex-col gap-5"
    x-data="{
        closed: [],
        query: '',
        term() {
            return this.query.trim().toLowerCase();
        },
        shows(ancestors, text) {
            return this.term() === '' ? ! ancestors.some((id) => this.closed.includes(id)) : text.includes(this.term());
        },
        toggle(id) {
            this.closed = this.closed.includes(id) ? this.closed.filter((other) => other !== id) : [...this.closed, id];
        },
        collapseAll() {
            this.closed = [...this.$root.querySelectorAll('[data-group]')].map((row) => Number(row.dataset.group));
        },
        matchesNothing() {
            return this.term() !== '' && ! [...this.$root.querySelectorAll('[data-search]')].some((row) => row.dataset.search.includes(this.term()));
        },
    }"
>
    @include('livewire.ledger._tabs', ['active' => 'accounts'])

    <h1 class="text-[30px] font-light">{{ __('nav.chart_of_accounts') }}</h1>

    @error('account') <x-alert tone="warning">{{ $message }}</x-alert> @enderror

    @if ($canManage && ($this->missingExtendedAccounts > 0 || $this->unlinkedExtendedAccounts > 0))
        <x-card>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex min-w-0 flex-1 basis-72 flex-col gap-1">
                    <h2 class="text-lg">{{ __('ledger_ui.extended_chart') }}</h2>
                    @if ($this->missingExtendedAccounts > 0)
                        <p class="text-sm text-ink-secondary">{{ __('ledger_ui.extended_chart_text', ['count' => $this->missingExtendedAccounts]) }}</p>
                    @else
                        <p class="text-sm text-ink-secondary">{{ __('ledger_ui.extended_categories_text', ['count' => $this->unlinkedExtendedAccounts]) }}</p>
                    @endif
                </div>
                <x-button wire:click="installExtendedChart" wire:loading.attr="disabled">{{ $this->missingExtendedAccounts > 0 ? __('ledger_ui.install_extended_chart') : __('ledger_ui.link_extended_categories') }}</x-button>
            </div>
        </x-card>
    @endif

    @if ($canManage)
        <x-card>
            <form wire:submit="save" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:items-end">
                <x-select :label="__('ledger_ui.parent')" name="parent_id" wire:model="parent_id">
                    <option value="">—</option>
                    @foreach ($this->accounts->where('is_postable', false)->whereNull('archived_at') as $group)
                        <option value="{{ $group->id }}">{{ $group->code }} · {{ $group->name() }}</option>
                    @endforeach
                </x-select>
                <x-input :label="__('ledger_ui.code')" name="code" wire:model="code" dir="ltr" />
                <x-input :label="__('ledger_ui.name_ar')" name="name_ar" wire:model="name_ar" dir="rtl" />
                <x-input :label="__('ledger_ui.name_en')" name="name_en" wire:model="name_en" dir="ltr" />
                <label class="flex items-start gap-3">
                    <input type="checkbox" wire:model="is_group" class="mt-1 size-5 accent-brand">
                    <span class="flex flex-col gap-0.5">
                        <span class="text-sm font-bold">{{ __('ledger_ui.is_group') }}</span>
                        <span class="text-xs text-ink-muted">{{ __('ledger_ui.is_group_text') }}</span>
                    </span>
                </label>
                <x-button type="submit" class="h-12">{{ __('ledger_ui.add_account') }}</x-button>
            </form>
        </x-card>
    @endif

    <x-card padding="p-0" class="overflow-hidden">
        <div class="flex flex-wrap items-center gap-3 px-5 pt-5 pb-4">
            <div class="min-w-0 flex-1 basis-56">
                <x-input name="account_search" type="search" x-model="query" autocomplete="off" :placeholder="__('ledger_ui.search_accounts')" :aria-label="__('ledger_ui.search_accounts')" />
            </div>
            <span class="text-sm text-ink-muted">{{ __('ledger_ui.accounts_count', ['count' => count($this->tree)]) }}</span>
            <span class="inline-flex gap-1">
                <x-button variant="ghost" size="sm" x-on:click="closed = []">{{ __('ledger_ui.expand_all') }}</x-button>
                <x-button variant="ghost" size="sm" x-on:click="collapseAll()">{{ __('ledger_ui.collapse_all') }}</x-button>
            </span>
        </div>

        <x-table stacked>
            <thead class="max-sm:hidden">
                <tr class="text-xs font-bold text-ink-muted">
                    <th class="border-b border-line px-5 py-2.5 text-start">{{ __('ledger_ui.code') }}</th>
                    <th class="border-b border-line px-3 py-2.5 text-start">{{ __('ledger_ui.account') }}</th>
                    <th class="border-b border-line px-3 py-2.5 text-start">{{ __('ledger_ui.type') }}</th>
                    <th class="border-b border-line px-3 py-2.5 text-end">{{ __('ledger_ui.balance') }}</th>
                    <th class="border-b border-line px-5 py-2.5"><span class="sr-only">{{ __('members.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="block sm:table-row-group">
                @foreach ($this->tree as $row)
                    @php
                        $account = $row['account'];
                        $canArchive = $canManage && $account->is_postable && ! $account->isArchived();
                        $canDelete = $canManage && ! $account->isArchived() && $account->system_key === null && ! $row['has_children'] && ! in_array($account->id, $this->linkedAccountIds, true);
                    @endphp
                    <tr
                        wire:key="account-{{ $account->id }}"
                        x-show="shows([{{ implode(',', $row['ancestors']) }}], $el.dataset.search)"
                        data-search="{{ mb_strtolower($account->code.' '.$account->name_ar.' '.$account->name_en) }}"
                        @if ($row['has_children']) data-group="{{ $account->id }}" @endif
                        @class(['grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-2 border-b border-subtle px-4 py-3 sm:table-row sm:p-0', 'opacity-60' => $account->isArchived()])
                    >
                        <td class="tabular col-start-1 row-start-1 text-ink-muted sm:px-5 sm:py-3 sm:text-ink">{{ $account->code }}</td>
                        <td class="col-start-2 row-start-1 min-w-0 sm:px-3 sm:py-3">
                            <div class="flex min-w-0 items-center gap-1.5" style="padding-inline-start: {{ $row['depth'] * 1.25 }}rem">
                                @if ($row['has_children'])
                                    <button
                                        type="button"
                                        x-on:click="toggle({{ $account->id }})"
                                        x-bind:aria-expanded="! closed.includes({{ $account->id }})"
                                        aria-label="{{ __('ledger_ui.toggle_group', ['name' => $account->name()]) }}"
                                        class="flex size-6 shrink-0 items-center justify-center rounded-full text-ink-muted transition-colors hover:bg-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                                    >
                                        <svg class="size-4 transition-transform duration-200" x-bind:class="closed.includes({{ $account->id }}) && '-rotate-90 rtl:rotate-90'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                                    </button>
                                @else
                                    <span class="size-6 shrink-0" aria-hidden="true"></span>
                                @endif
                                <span @class(['min-w-0', 'font-bold' => ! $account->is_postable])>{{ $account->name() }}</span>
                            </div>
                        </td>
                        <td @class(['col-span-3 col-start-1 row-start-2 sm:px-3 sm:py-3', 'max-sm:hidden' => ! $account->isArchived()])>
                            <x-pill>{{ $account->type->label() }}</x-pill>
                            @if ($account->isArchived()) <x-pill>{{ __('workspaces.archived') }}</x-pill> @endif
                        </td>
                        <td @class(['col-start-3 row-start-1 text-end sm:px-3 sm:py-3', 'font-bold' => ! $account->is_postable])>
                            @if ($row['balance_minor'] !== 0)
                                <x-money :money="\Brick\Money\Money::ofMinor($row['balance_minor'], $workspace->base_currency)" />
                            @else
                                <span class="text-ink-muted">—</span>
                            @endif
                        </td>
                        <td class="col-span-3 col-start-1 row-start-2 justify-self-end max-sm:[&:not(:has(*))]:hidden sm:px-5 sm:py-3 sm:text-end">
                            @if ($canArchive || $canDelete)
                                <span class="inline-flex gap-2">
                                    @if ($canArchive)
                                        <x-button variant="ghost" size="sm" wire:click="archive({{ $account->id }})">{{ __('parties.archive') }}</x-button>
                                    @endif
                                    @if ($canDelete)
                                        <x-button variant="danger-soft" size="sm" wire:click="delete({{ $account->id }})">{{ __('ledger_ui.delete') }}</x-button>
                                    @endif
                                </span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-table>

        <p x-show="matchesNothing()" x-cloak class="px-5 py-6 text-center text-sm text-ink-muted">{{ __('ledger_ui.no_matching_accounts') }}</p>
    </x-card>
</div>
