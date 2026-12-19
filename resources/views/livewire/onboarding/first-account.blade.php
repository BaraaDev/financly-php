@php
    $suggested = \App\Livewire\Onboarding\FirstAccount::SUGGESTED_CURRENCIES;
    $isOther = ! in_array($base_currency, $suggested, true);
@endphp

<div class="flex flex-col gap-8">
    <div class="-mx-4 -mt-6 flex flex-wrap items-center justify-between gap-4 border-b border-line bg-surface px-4 py-4 sm:-mx-8 sm:px-8">
        <a href="{{ route('home') }}" class="flex items-center gap-2.5">
            <x-logo class="size-9" />
            <span class="text-xl font-bold text-ink" dir="ltr">Financly</span>
        </a>
        <ol class="flex flex-wrap items-center gap-3 text-[15px]" aria-label="{{ __('accounts.onboarding.title') }}">
            <li class="flex items-center gap-2 font-bold text-ink">
                <span class="flex size-8 items-center justify-center rounded-full bg-brand text-on-brand" aria-hidden="true">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg>
                </span>
                {{ __('accounts.onboarding.steps.type') }}
            </li>
            <li class="h-0.5 w-12 bg-brand" aria-hidden="true"></li>
            <li class="flex items-center gap-2 font-bold text-ink" aria-current="step">
                <span class="flex size-8 items-center justify-center rounded-full bg-brand text-sm text-on-brand">2</span>
                {{ __('accounts.onboarding.steps.currency_account') }}
            </li>
            <li class="h-0.5 w-12 bg-line" aria-hidden="true"></li>
            <li class="flex items-center gap-2 text-ink-secondary">
                <span class="flex size-8 items-center justify-center rounded-full bg-raised text-sm">3</span>
                {{ __('accounts.onboarding.steps.ready') }}
            </li>
        </ol>
        <button type="button" wire:click="skip" class="text-[15px] text-ink-secondary hover:text-ink">{{ __('accounts.onboarding.skip') }}</button>
    </div>

    <div class="mx-auto grid w-full max-w-6xl items-start gap-8 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <x-card padding="p-6 sm:p-10" class="flex flex-col gap-7">
            <div class="flex flex-col gap-2">
                <h1 class="text-[34px] font-light">{{ __('accounts.onboarding.title') }}</h1>
                <p class="text-[17px] text-ink-secondary">{{ __('accounts.onboarding.text') }}</p>
            </div>

            <form wire:submit="continue" class="flex flex-col gap-7">
                <fieldset class="flex flex-col gap-3" @disabled($locked)>
                    <legend class="pb-3 text-[17px] font-bold text-ink">{{ __('accounts.onboarding.base_currency') }}</legend>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        @foreach ($suggested as $code)
                            @php($currency = $this->currencies->firstWhere('code', $code))
                            <label wire:key="currency-{{ $code }}" @class([
                                'flex h-16 cursor-pointer items-center justify-center gap-3 rounded-xl border text-[15px]',
                                'border-2 border-brand bg-positive-bg font-bold text-positive' => $base_currency === $code,
                                'border-line-strong text-ink-body hover:bg-raised' => $base_currency !== $code,
                            ])>
                                <input type="radio" wire:model.live="base_currency" value="{{ $code }}" class="sr-only">
                                <span>{{ $currency?->name() }}</span>
                                <span class="font-bold" dir="ltr">{{ $code }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <label for="onboarding-other-currency" class="sr-only">{{ __('accounts.onboarding.other_currency') }}</label>
                        <x-select id="onboarding-other-currency" wire:model.live="base_currency" size="xl" :highlighted="$isOther"> ! $isOther,
                        ])>
                            <option value="{{ $isOther ? $base_currency : '' }}" @selected(! $isOther)>{{ $isOther ? $base_currency : __('accounts.onboarding.other_currency') }}</option>
                            @foreach ($this->currencies->reject(fn ($currency) => in_array($currency->code, $suggested, true)) as $currency)
                                <option wire:key="other-{{ $currency->code }}" value="{{ $currency->code }}">{{ $currency->name() }} ({{ $currency->code }})</option>
                            @endforeach
                        </x-select>
                    </div>
                    @error('base_currency') <p class="text-sm text-danger">{{ $message }}</p> @enderror
                </fieldset>

                <fieldset class="flex flex-col gap-3">
                    <legend class="pb-3 text-[17px] font-bold text-ink">{{ __('accounts.onboarding.account_kind') }}</legend>
                    <div class="grid grid-cols-3 gap-3 sm:grid-cols-5">
                        @foreach ($kinds as $kind)
                            <label wire:key="kind-{{ $kind->value }}" @class([
                                'flex h-16 cursor-pointer items-center justify-center rounded-xl border text-[17px]',
                                'border-2 border-brand bg-positive-bg font-bold text-positive' => $form->kind === $kind->value,
                                'border-line-strong text-ink-body hover:bg-raised' => $form->kind !== $kind->value,
                            ])>
                                <input type="radio" wire:model.live="form.kind" value="{{ $kind->value }}" class="sr-only">
                                {{ $kind->label() }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-input :label="__('accounts.name')" name="form.name" wire:model="form.name" :placeholder="__('accounts.name_placeholder')" />
                    <x-input
                        :label="$form->kind === 'card' ? __('accounts.opening_balance_card') : __('accounts.opening_balance')"
                        name="form.opening_balance"
                        wire:model.live.debounce.300ms="form.opening_balance"
                        inputmode="decimal"
                        dir="ltr"
                        placeholder="0.00"
                        :suffix="$base_currency"
                    />
                </div>

                <div class="flex items-center justify-between gap-3">
                    <x-button variant="secondary" size="lg" x-on:click="history.back()">{{ __('accounts.onboarding.back') }}</x-button>
                    <x-button type="submit" size="lg">{{ __('accounts.onboarding.continue') }}</x-button>
                </div>
            </form>
        </x-card>

        <aside class="flex flex-col gap-4">
            <h2 class="font-bold text-ink-secondary">{{ __('accounts.onboarding.preview_title') }}</h2>
            <div class="flex flex-col gap-2 grad-meadow rounded-card px-7 py-7">
                <span class="text-sm opacity-80">{{ __('accounts.onboarding.starting_net_worth') }}</span>
                <span class="flex items-baseline gap-2">
                    <span class="tabular dot-matrix text-[44px] leading-tight" dir="ltr">{{ $this->startingNetWorth }}</span>
                    <span class="text-lg opacity-80">{{ \App\Support\Money\MoneyFormatter::currencyLabel($base_currency) }}</span>
                </span>
                <span class="text-sm opacity-80">{{ __('accounts.onboarding.preview_note') }}</span>
            </div>
            <x-card class="flex flex-col gap-3">
                <h3 class="font-bold">{{ __('accounts.onboarding.next_title') }}</h3>
                <ul class="flex flex-col gap-2.5 text-[15px] text-ink-body">
                    @foreach (__('accounts.onboarding.next') as $item)
                        <li>· {{ $item }}</li>
                    @endforeach
                </ul>
            </x-card>
        </aside>
    </div>
</div>
