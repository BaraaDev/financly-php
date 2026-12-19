@use('App\Support\Money\MoneyFormatter')

<div>
    <x-dialog name="transaction-form" :title="$form->editing ? __('transactions.edit') : __('transactions.new')" class="max-h-[92vh] max-w-xl overflow-y-auto">
        {{-- The form is drawn only once opened, so pages that never open it do not read its accounts, parties and categories. --}}
        @if ($opened)
        @php
            $source = $this->sourceAccount;
            $destination = $this->destinationAccount;
            $isTransfer = $form->kind === 'transfer';
            $differentCurrencies = $isTransfer && $source && $destination && $source->currency !== $destination->currency;
        @endphp

            <form wire:submit="save" class="flex flex-col gap-5">
                <div role="radiogroup" aria-label="{{ __('transactions.kind') }}" class="grid grid-cols-3 gap-1 rounded-2xl bg-raised p-1.5">
                    @foreach ($kinds as $kind)
                        <label wire:key="kind-{{ $kind->value }}" @class([
                            'flex h-11 cursor-pointer items-center justify-center rounded-xl text-[15px]',
                            'bg-surface font-bold text-ink shadow-sm' => $form->kind === $kind->value,
                            'text-ink-secondary' => $form->kind !== $kind->value,
                        ])>
                            <input type="radio" wire:model.live="form.kind" value="{{ $kind->value }}" class="sr-only">
                            {{ $kind->label() }}
                        </label>
                    @endforeach
                </div>

                <div class="flex flex-col items-center gap-2">
                    <label for="transaction-amount" class="sr-only">{{ $isTransfer ? __('transactions.amount_sent') : __('transactions.amount') }}</label>
                    <input
                        id="transaction-amount"
                        wire:model.live.debounce.400ms="form.amount"
                        inputmode="decimal"
                        dir="ltr"
                        placeholder="0.00"
                        autocomplete="off"
                        @class([
                            'tabular w-full border-0 bg-transparent text-center text-5xl font-bold text-ink outline-none placeholder:text-ink-muted/50',
                        ])
                    >
                    <span class="rounded-full border border-line px-3 py-1 text-sm font-bold text-ink-secondary" dir="ltr">
                        {{ $source?->currency ?? $workspace->base_currency }} · {{ MoneyFormatter::currencyLabel($source?->currency ?? $workspace->base_currency) }}
                    </span>
                    @error('form.amount') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                @unless ($isTransfer)
                    <fieldset
                        class="flex min-w-0 flex-col gap-2"
                        x-data="{
                            query: '',
                            term() { return this.query.trim().toLowerCase() },
                            matchesNothing() { return this.term() !== '' && ! [...this.$refs.categories.children].some((chip) => chip.dataset.search.includes(this.term())) },
                        }"
                    >
                        <legend class="pb-2 text-sm font-bold text-ink">{{ __('transactions.category') }}</legend>
                        @php($mainCategories = $this->categories->whereNull('parent_id')->keyBy('id'))
                        @if ($this->categories->count() > 12)
                            <x-input name="category_search" type="search" x-model="query" x-on:keydown.enter="$event.preventDefault()" autocomplete="off" :placeholder="__('transactions.search_categories')" :aria-label="__('transactions.search_categories')" />
                        @endif
                        <div x-ref="categories" class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                            @foreach ($this->categories as $category)
                                @php($main = $mainCategories->get($category->parent_id))
                                <button
                                    type="button"
                                    wire:key="category-{{ $category->ulid }}"
                                    wire:click="pickCategory('{{ $category->ulid }}')"
                                    x-show="$el.dataset.search.includes(term())"
                                    data-search="{{ mb_strtolower(implode(' ', array_filter([$category->name_ar, $category->name_en, $main?->name_ar, $main?->name_en]))) }}"
                                    aria-pressed="{{ $form->category === $category->ulid ? 'true' : 'false' }}"
                                    @class([
                                        'flex h-12 shrink-0 items-center gap-2 rounded-2xl border px-4 text-[15px]',
                                        'border-2 border-brand bg-positive-bg font-bold text-ink' => $form->category === $category->ulid,
                                        'border-line-strong text-ink-body hover:bg-raised' => $form->category !== $category->ulid,
                                    ])
                                >
                                    <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $category->iconPath() }}"/></svg>
                                    {{ $category->name() }}
                                </button>
                            @endforeach
                        </div>
                        <p x-show="matchesNothing()" x-cloak class="text-sm text-ink-muted">{{ __('transactions.no_matching_categories') }}</p>
                        @error('form.category') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    </fieldset>
                @endunless

                <div class="flex flex-col divide-y divide-line rounded-2xl border border-line px-4">
                    <div class="flex items-center gap-3 py-3">
                        <label for="transaction-account" class="w-24 shrink-0 text-sm text-ink-secondary">{{ $isTransfer ? __('transactions.from_account') : __('transactions.account') }}</label>
                        <x-select id="transaction-account" wire:model.live="form.money_account" variant="plain" class="flex-1">
                            @foreach ($this->accounts as $account)
                                <option wire:key="account-{{ $account->ulid }}" value="{{ $account->ulid }}">{{ $account->name }}</option>
                            @endforeach
                        </x-select>
                        @if ($this->sourceBalance)
                            <span class="tabular text-sm text-ink-muted" dir="ltr">{{ MoneyFormatter::wholeSigned($this->sourceBalance) }}</span>
                        @endif
                    </div>
                    @error('form.money_account') <p class="py-2 text-sm text-danger">{{ $message }}</p> @enderror

                    @if ($isTransfer)
                        <div class="flex items-center gap-3 py-3">
                            <label for="transaction-to-account" class="w-24 shrink-0 text-sm text-ink-secondary">{{ __('transactions.to_account') }}</label>
                            <x-select id="transaction-to-account" wire:model.live="form.to_money_account" variant="plain" class="flex-1">
                                <option value="">—</option>
                                @foreach ($this->accounts as $account)
                                    <option wire:key="to-account-{{ $account->ulid }}" value="{{ $account->ulid }}">{{ $account->name }}</option>
                                @endforeach
                            </x-select>
                        </div>
                        @error('form.to_money_account') <p class="py-2 text-sm text-danger">{{ $message }}</p> @enderror

                        @if ($differentCurrencies)
                            <div class="flex flex-col gap-1 py-3">
                                <div class="flex items-center gap-3">
                                    <label for="transaction-to-amount" class="w-24 shrink-0 text-sm text-ink-secondary">{{ __('transactions.amount_received') }}</label>
                                    <input id="transaction-to-amount" wire:model.live.debounce.400ms="form.to_amount" inputmode="decimal" dir="ltr" placeholder="0.00" class="tabular min-w-0 flex-1 border-0 bg-transparent font-bold text-ink outline-none">
                                    <span class="text-sm font-bold text-ink-secondary">{{ $destination->currency }}</span>
                                </div>
                                @if ($this->impliedRate)
                                    <p class="text-sm text-ink-secondary">{{ __('transactions.implied_rate', ['rate' => MoneyFormatter::rate(\Brick\Math\BigDecimal::of($this->impliedRate))]) }}</p>
                                @endif
                                @error('form.to_amount') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                            </div>
                        @endif
                    @endif

                    <div class="flex items-center gap-3 py-3">
                        <label for="transaction-date" class="w-24 shrink-0 text-sm text-ink-secondary">{{ __('transactions.date') }}</label>
                        <x-date-picker id="transaction-date" wire:model="form.occurred_on" variant="plain" class="flex-1" />
                    </div>
                    @error('form.occurred_on') <p class="py-2 text-sm text-danger">{{ $message }}</p> @enderror

                    <div class="flex items-center gap-3 py-3">
                        <label for="transaction-description" class="w-24 shrink-0 text-sm text-ink-secondary">{{ __('transactions.description') }}</label>
                        <input id="transaction-description" wire:model="form.description" placeholder="{{ __('transactions.description_placeholder') }}" class="min-w-0 flex-1 border-0 bg-transparent text-ink outline-none placeholder:text-ink-muted">
                    </div>

                    @unless ($isTransfer)
                        <div class="flex items-center gap-3 py-3">
                            <label for="transaction-party" class="w-24 shrink-0 text-sm text-ink-secondary">{{ __('transactions.party') }}</label>
                            <x-select id="transaction-party" wire:model="form.party" variant="plain" class="flex-1">
                                <option value="">{{ __('transactions.no_party') }}</option>
                                @foreach ($this->parties as $party)
                                    <option wire:key="party-{{ $party->ulid }}" value="{{ $party->ulid }}">{{ $party->name }}</option>
                                @endforeach
                            </x-select>
                        </div>
                    @endunless

                    <div x-data="{ note: @js(filled($form->note)) }" class="flex flex-col gap-3 py-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="w-24 shrink-0 text-sm text-ink-secondary">{{ __('transactions.extras') }}</span>
                            <button type="button" x-on:click="note = ! note" class="rounded-xl border border-dashed border-line-strong px-3.5 py-2 text-sm text-ink-body">{{ __('transactions.note') }}</button>
                            <label class="cursor-pointer rounded-xl border border-dashed border-line-strong px-3.5 py-2 text-sm text-ink-body">
                                {{ __('transactions.receipt') }}
                                <input type="file" wire:model="form.attachments" multiple accept="image/*,application/pdf" class="sr-only">
                            </label>
                        </div>
                        <textarea x-show="note" x-cloak wire:model="form.note" rows="2" aria-label="{{ __('transactions.note') }}" class="rounded-2xl border border-line bg-raised p-3.5 text-sm text-ink"></textarea>
                        @if ($form->attachments !== [])
                            <ul class="flex flex-wrap gap-2">
                                @foreach ($form->attachments as $index => $upload)
                                    <li wire:key="upload-{{ $index }}" class="flex items-center gap-2 rounded-lg bg-raised px-3 py-1.5 text-xs">
                                        <span class="max-w-40 truncate">{{ $upload->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="removeUpload({{ $index }})" class="font-bold text-danger">{{ __('transactions.remove_attachment') }}</button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        <p class="text-xs text-ink-muted">{{ __('transactions.receipts_hint') }}</p>
                        @error('form.attachments') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                        @error('form.attachments.*') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>

                @if (! $isTransfer && ! $form->editing && ! $form->occurrence)
                    <div class="flex flex-col gap-3 rounded-2xl border border-line px-4 py-3">
                        <label class="flex items-center gap-3 text-sm font-bold text-ink">
                            <input type="checkbox" wire:model.live="form.repeat" class="size-5 accent-brand">
                            {{ __('recurring.repeat_toggle') }}
                        </label>
                        @if ($form->repeat)
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-select :label="__('recurring.frequency')" name="form.repeat_frequency" wire:model.live="form.repeat_frequency">
                                    @foreach ($frequencies as $frequency)
                                        <option value="{{ $frequency->value }}">{{ $frequency->label() }}</option>
                                    @endforeach
                                </x-select>
                                <x-input :label="__('recurring.interval')" name="form.repeat_interval" wire:model="form.repeat_interval" type="number" min="1" dir="ltr" />
                                <x-select :label="__('recurring.end')" name="form.repeat_end_mode" wire:model.live="form.repeat_end_mode">
                                    @foreach ($endModes as $endMode)
                                        <option value="{{ $endMode->value }}">{{ $endMode->label() }}</option>
                                    @endforeach
                                </x-select>
                                @if ($form->repeat_end_mode === 'on_date')
                                    <x-input :label="__('recurring.ends_on')" name="form.repeat_ends_on" wire:model="form.repeat_ends_on" type="date" dir="ltr" />
                                @elseif ($form->repeat_end_mode === 'after_count')
                                    <x-input :label="__('recurring.max_occurrences')" name="form.repeat_max" wire:model="form.repeat_max" type="number" min="2" dir="ltr" />
                                @endif
                            </div>
                            <fieldset class="flex flex-wrap gap-2">
                                <legend class="pb-2 text-sm font-bold text-ink">{{ __('recurring.mode') }}</legend>
                                @foreach ($modes as $mode)
                                    <label wire:key="mode-{{ $mode->value }}" @class([
                                        'flex h-10 cursor-pointer items-center rounded-xl border px-4 text-sm',
                                        'border-2 border-brand bg-positive-bg font-bold text-positive' => $form->repeat_mode === $mode->value,
                                        'border-line-strong text-ink-body' => $form->repeat_mode !== $mode->value,
                                    ])>
                                        <input type="radio" wire:model.live="form.repeat_mode" value="{{ $mode->value }}" class="sr-only">{{ $mode->label() }}
                                    </label>
                                @endforeach
                            </fieldset>
                        @endif
                    </div>
                @endif

                @if ($this->overBalance)
                    <p class="flex items-center gap-2 text-sm text-warning" role="status">
                        <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/></svg>
                        {{ __('transactions.over_balance') }}
                    </p>
                @endif

                @if ($ledgerError)
                    <x-alert tone="danger">{{ $ledgerError }}</x-alert>
                @endif

                @if ($missingRate)
                    <div class="flex flex-col gap-3 rounded-2xl border border-warning/40 bg-warning-bg p-4">
                        <p class="font-bold text-warning">{{ __('transactions.missing_rate_title', $missingRate) }}</p>
                        @can('create', \App\Models\ExchangeRate::class)
                            <p class="text-sm text-ink-body">{{ __('transactions.missing_rate_text') }}</p>
                            <x-input
                                :label="__('transactions.rate_for_day', $missingRate)"
                                name="rateValue"
                                wire:model="rateValue"
                                inputmode="decimal"
                                dir="ltr"
                                :suffix="$missingRate['to']"
                            />
                            <x-button wire:click="saveRate">{{ __('transactions.save_rate') }}</x-button>
                        @else
                            <p class="text-sm text-ink-body">{{ __('transactions.missing_rate_no_permission', ['people' => $workspace->owner->name]) }}</p>
                        @endcan
                    </div>
                @endif

                @if ($conflict)
                    <div class="flex flex-col gap-3 rounded-2xl border border-warning/40 p-4">
                        <p class="flex items-center gap-2 font-bold text-ink"><span class="size-2 rounded-full bg-warning"></span>{{ __('transactions.conflict_title') }}</p>
                        <p class="text-sm text-ink-body">{{ __('transactions.conflict_text', ['name' => $conflict['by']]) }}</p>
                        @if ($comparing)
                            <div class="grid grid-cols-3 gap-x-3 gap-y-1 text-sm">
                                <span></span><span class="font-bold">{{ __('transactions.yours') }}</span><span class="font-bold">{{ __('transactions.latest') }}</span>
                                @foreach ($conflict['mine'] as $label => $value)
                                    <span class="text-ink-secondary">{{ $label }}</span>
                                    <span>{{ $value }}</span>
                                    <span @class(['font-bold text-warning' => $value !== $conflict['latest'][$label]])>{{ $conflict['latest'][$label] }}</span>
                                @endforeach
                            </div>
                        @endif
                        <div class="flex flex-wrap gap-2">
                            <x-button wire:click="showLatest">{{ __('transactions.show_latest') }}</x-button>
                            <x-button variant="secondary" wire:click="$toggle('comparing')">{{ __('transactions.compare') }}</x-button>
                        </div>
                    </div>
                @endif

                <x-button type="submit" size="lg" class="w-full" wire:loading.attr="disabled" wire:target="save, form.attachments">{{ __('transactions.save.'.$form->kind) }}</x-button>
            </form>
        @endif
    </x-dialog>
</div>
