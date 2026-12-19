<div>
    <x-dialog name="account-form" :title="$form->editingId ? __('accounts.edit') : __('accounts.add')">
        @if ($opened)
        <form wire:submit="save" class="flex flex-col gap-4">
            @unless ($form->editingId)
                <fieldset class="flex flex-col gap-2">
                    <legend class="pb-2 text-sm font-bold text-ink">{{ __('accounts.kind') }}</legend>
                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                        @foreach ($kinds as $kind)
                            <label wire:key="kind-{{ $kind->value }}" @class([
                                'flex h-12 cursor-pointer items-center justify-center rounded-full border text-sm',
                                'border-2 border-brand bg-positive-bg font-bold text-positive' => $form->kind === $kind->value,
                                'border-line-strong text-ink-body hover:bg-raised' => $form->kind !== $kind->value,
                            ])>
                                <input type="radio" wire:model.live="form.kind" value="{{ $kind->value }}" class="sr-only">
                                {{ $kind->label() }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endunless

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('accounts.name')" name="form.name" wire:model="form.name" :placeholder="__('accounts.name_placeholder')" />
                <x-input :label="__('accounts.institution')" name="form.institution" wire:model="form.institution" />

                @unless ($form->editingId)
                    <x-select :label="__('accounts.currency')" name="form.currency" wire:model.live="form.currency">
                        @foreach ($this->currencies as $currency)
                            <option value="{{ $currency->code }}">{{ $currency->code }} · {{ $currency->name() }}</option>
                        @endforeach
                    </x-select>
                    <x-input
                        :label="$form->kind === 'card' ? __('accounts.opening_balance_card') : __('accounts.opening_balance')"
                        name="form.opening_balance"
                        wire:model="form.opening_balance"
                        inputmode="decimal"
                        dir="ltr"
                        placeholder="0.00"
                        :suffix="$form->currency"
                    />
                @endunless

                @if ($form->kind === 'card')
                    <x-input :label="__('accounts.credit_limit')" name="form.credit_limit" wire:model="form.credit_limit" inputmode="decimal" dir="ltr" :suffix="$form->currency" />
                    <x-input :label="__('accounts.payment_day')" name="form.payment_day" wire:model="form.payment_day" type="number" min="1" max="31" dir="ltr" />
                @else
                    <x-input :label="__('accounts.low_balance')" name="form.low_balance" wire:model="form.low_balance" inputmode="decimal" dir="ltr" :suffix="$form->currency" />
                @endif
            </div>

            <div class="flex justify-end gap-2">
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('accounts.cancel') }}</x-button>
                <x-button type="submit">{{ __('accounts.save') }}</x-button>
            </div>
        </form>
        @endif
    </x-dialog>
</div>
