@use('App\Support\Money\MoneyFormatter')

<div>
    <x-dialog name="debt-form" :title="__('debts.form.title')" class="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
        {{-- The form is drawn only once opened, so pages that never open it do not read its accounts, parties and categories. --}}
        @if ($opened)
        @php
            $preview = $this->preview;
            $principalTotal = collect($preview)->sum(fn ($row) => (float) $row['principal']);
            $interestTotal = collect($preview)->sum(fn ($row) => (float) ($row['interest'] ?? 0));
        @endphp

            <form wire:submit="save" class="flex flex-col gap-4">
                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-bold text-ink">{{ __('debts.form.direction') }}</span>
                    <div class="flex flex-wrap gap-2" role="radiogroup">
                        @foreach ($directions as $option)
                            <x-filter-chip :active="$direction === $option->value" wire:click="$set('direction', '{{ $option->value }}')" wire:key="direction-{{ $option->value }}">{{ $option->label() }}</x-filter-chip>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <x-select name="party" id="debt-party" :label="__('debts.form.party')" wire:model.live="party">
                        <option value="">{{ __('debts.form.choose_party') }}</option>
                        @foreach ($this->parties as $option)
                            <option wire:key="debt-party-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->name }}</option>
                        @endforeach
                    </x-select>
                    @if ($party === '')
                        <x-input name="new_party_name" id="debt-new-party" :label="__('debts.form.new_party_name')" wire:model="new_party_name" />
                    @endif
                </div>

                <x-input name="title" id="debt-title" :label="__('debts.form.title_label')" :placeholder="__('debts.form.title_placeholder')" wire:model="title" />

                <div class="grid gap-3 sm:grid-cols-[2fr_1fr_1.4fr]">
                    <x-input name="amount" id="debt-amount" :label="__('debts.form.amount')" wire:model.live.debounce.400ms="amount" inputmode="decimal" dir="ltr" />
                    <x-select name="currency" id="debt-currency" :label="__('debts.form.currency')" wire:model.live="currency">
                        @foreach ($this->currencies as $code)
                            <option value="{{ $code }}">{{ $code }}</option>
                        @endforeach
                    </x-select>
                    <x-input name="started_on" id="debt-started-on" type="date" :label="__('debts.form.started_on')" wire:model.live="started_on" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-bold text-ink">{{ __('debts.form.origin') }}</span>
                    <div class="flex flex-wrap gap-2" role="radiogroup">
                        @foreach ($origins as $option)
                            <x-filter-chip :active="$origin === $option->value" wire:click="$set('origin', '{{ $option->value }}')" wire:key="origin-{{ $option->value }}">{{ $option->label() }}</x-filter-chip>
                        @endforeach
                    </div>
                </div>

                @if ($origin === 'account_movement')
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-select name="money_account" id="debt-account" :label="__('debts.form.account_'.$direction)" wire:model.live="money_account">
                            @foreach ($this->accounts as $option)
                                <option wire:key="debt-account-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->name }} · {{ MoneyFormatter::currencyLabel($option->currency) }}</option>
                            @endforeach
                        </x-select>
                        @if ($this->account && $this->account->currency !== $currency)
                            <x-input name="account_amount" id="debt-account-amount" :label="__('debts.form.account_amount')" wire:model="account_amount" inputmode="decimal" dir="ltr" :suffix="MoneyFormatter::currencyLabel($this->account->currency)" />
                        @endif
                    </div>
                @else
                    <p class="rounded-xl bg-raised px-4 py-3 text-sm text-ink-secondary">{{ __('debts.form.existing_hint') }}</p>
                @endif

                <fieldset class="flex flex-col gap-3 rounded-xl border border-line p-4">
                    <legend class="px-1 text-sm font-bold text-ink">{{ __('debts.form.schedule') }}</legend>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <x-input name="installments_count" id="debt-count" type="number" min="1" max="360" :label="__('debts.form.installments_count')" wire:model.live.debounce.400ms="installments_count" />
                        <x-select name="frequency" id="debt-frequency" :label="__('debts.form.frequency')" wire:model.live="frequency" :disabled="$installments_count <= 1">
                            @foreach ($frequencies as $option)
                                <option value="{{ $option->value }}">{{ $option->label() }}</option>
                            @endforeach
                        </x-select>
                        <x-input name="first_due_on" id="debt-first-due" type="date" :label="__('debts.form.first_due_on')" wire:model.live="first_due_on" />
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <span class="text-sm font-bold text-ink">{{ __('debts.form.interest') }}</span>
                        @include('livewire.debts.partials.interest-fields', ['prefix' => '', 'interestModel' => $interest_model])
                    </div>

                    @if ($preview !== [])
                        <div class="flex flex-col gap-2">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <span class="text-sm font-bold text-ink">{{ __('debts.form.preview') }}</span>
                                <span class="text-xs text-ink-secondary">{{ __('debts.form.preview_total', ['principal' => number_format($principalTotal, 2), 'interest' => number_format($interestTotal, 2)]) }}</span>
                            </div>
                            <p class="text-xs text-ink-muted">{{ __('debts.form.preview_hint') }}</p>
                            @error('schedule') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                            <div class="max-h-64 overflow-y-auto rounded-xl border border-line">
                                <table class="block w-full text-sm sm:table">
                                    <thead class="sticky top-0 bg-raised text-ink-secondary max-sm:hidden">
                                        <tr>
                                            <th class="px-3 py-2 text-start">#</th>
                                            <th class="px-3 py-2 text-start">{{ __('debts.show.schedule_columns.due_on') }}</th>
                                            <th class="px-3 py-2 text-start">{{ __('debts.show.schedule_columns.principal') }}</th>
                                            @if ($interest_model !== 'none')
                                                <th class="px-3 py-2 text-start">{{ __('debts.show.schedule_columns.interest') }}</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody class="block sm:table-row-group">
                                        @foreach ($preview as $index => $row)
                                            <tr wire:key="preview-{{ $index }}" class="grid grid-cols-[auto_minmax(0,1fr)_minmax(0,1fr)] items-center gap-x-2 gap-y-2 border-t border-subtle px-3 py-2.5 first:border-t-0 sm:table-row sm:p-0 sm:first:border-t">
                                                <td class="tabular col-start-1 row-start-1 text-ink-muted max-sm:min-w-5 sm:px-3 sm:py-1.5 sm:text-ink" dir="ltr">{{ $index + 1 }}</td>
                                                <td class="col-span-2 col-start-2 row-start-1 sm:px-3 sm:py-1.5"><x-date-picker wire:model.blur="schedule.{{ $index }}.due_on" aria-label="{{ __('debts.show.schedule_columns.due_on') }} {{ $index + 1 }}" size="sm" class="w-full sm:w-44" /></td>
                                                <td @class(['col-start-2 row-start-2 flex gap-x-2 gap-y-1 sm:table-cell sm:px-3 sm:py-1.5', 'col-span-2 items-center' => $interest_model === 'none', 'flex-col' => $interest_model !== 'none'])><span class="shrink-0 text-xs text-ink-muted sm:hidden" aria-hidden="true">{{ __('debts.show.schedule_columns.principal') }}</span><input type="text" inputmode="decimal" dir="ltr" wire:model.blur="schedule.{{ $index }}.principal" aria-label="{{ __('debts.show.schedule_columns.principal') }} {{ $index + 1 }}" class="h-9 w-full min-w-0 rounded-full border border-line bg-raised px-3 sm:w-28"></td>
                                                @if ($interest_model !== 'none')
                                                    <td class="col-start-3 row-start-2 flex flex-col gap-1 sm:table-cell sm:px-3 sm:py-1.5"><span class="shrink-0 text-xs text-ink-muted sm:hidden" aria-hidden="true">{{ __('debts.show.schedule_columns.interest') }}</span><input type="text" inputmode="decimal" dir="ltr" wire:model.blur="schedule.{{ $index }}.interest" aria-label="{{ __('debts.show.schedule_columns.interest') }} {{ $index + 1 }}" class="h-9 w-full min-w-0 rounded-full border border-line bg-raised px-3 sm:w-24"></td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </fieldset>

                <div class="grid gap-3 sm:grid-cols-2">
                    <x-input name="reason" id="debt-reason" :label="__('debts.form.reason')" wire:model="reason" />
                    <x-input name="repayment_method" id="debt-repayment" :label="__('debts.form.repayment_method')" wire:model="repayment_method" />
                    <x-input name="due_on" id="debt-due-on" type="date" :label="__('debts.form.due_on')" wire:model="due_on" />
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="debt-notes" class="text-sm font-bold text-ink">{{ __('debts.form.notes') }}</label>
                    <textarea id="debt-notes" wire:model="notes" rows="2" class="rounded-2xl border border-line bg-raised p-3.5 text-base"></textarea>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label class="text-sm font-bold text-ink" for="debt-documents">{{ __('debts.form.documents') }}</label>
                    <input id="debt-documents" type="file" wire:model="documents" multiple accept="image/*,application/pdf" class="text-sm">
                    <p class="text-xs text-ink-muted">{{ __('debts.form.documents_hint') }}</p>
                    @error('documents') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                    @error('documents.*') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </div>

                @if ($ledgerError)
                    <x-alert tone="danger">{{ $ledgerError }}</x-alert>
                @endif

                <div class="flex gap-2">
                    <x-button type="submit">{{ __('debts.form.save') }}</x-button>
                    <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
                </div>
            </form>
        @endif
    </x-dialog>
</div>
