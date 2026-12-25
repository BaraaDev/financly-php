<div class="mx-auto flex w-full max-w-4xl flex-col gap-5">
    <div class="flex flex-col gap-1">
        <h1 class="text-[30px] font-light">{{ __('apple_pay.title') }}</h1>
        <span class="text-[15px] text-ink-secondary">{{ __('apple_pay.subtitle', ['workspace' => $workspace->name]) }}</span>
    </div>

    <x-card class="flex flex-col gap-4">
        <div class="flex flex-col gap-1">
            <h2 class="text-lg">{{ __('apple_pay.pending_heading') }}</h2>
            <p class="text-sm text-ink-secondary">{{ __('apple_pay.pending_text') }}</p>
        </div>
        @forelse ($this->pending as $payment)
            <form wire:key="payment-{{ $payment->ulid }}" wire:submit="assign('{{ $payment->ulid }}')" class="flex flex-col gap-3 border-t border-line pt-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span class="font-bold text-ink">{{ $payment->merchant ?: __('apple_pay.no_merchant') }}</span>
                    <span dir="ltr" class="text-sm text-ink-secondary">{{ $payment->number }} {{ $payment->currency }} · {{ $payment->paid_on->toDateString() }}{{ $payment->card ? ' · '.$payment->card : '' }}</span>
                </div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-select :label="__('apple_pay.account')" name="choices.{{ $payment->ulid }}.account" wire:model="choices.{{ $payment->ulid }}.account">
                        <option value="">{{ __('apple_pay.choose') }}</option>
                        @foreach ($this->accounts as $option)
                            <option wire:key="account-{{ $payment->ulid }}-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->name }} · {{ $option->currency }}</option>
                        @endforeach
                    </x-select>
                    <x-select :label="__('apple_pay.category')" name="choices.{{ $payment->ulid }}.category" wire:model="choices.{{ $payment->ulid }}.category">
                        <option value="">{{ __('apple_pay.choose') }}</option>
                        @foreach ($this->categories as $option)
                            <option wire:key="category-{{ $payment->ulid }}-{{ $option->ulid }}" value="{{ $option->ulid }}">{{ $option->parent_id ? '— ' : '' }}{{ $option->name() }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="flex gap-2">
                    <x-button type="submit" size="sm">{{ __('apple_pay.record') }}</x-button>
                    <x-button type="button" variant="secondary" size="sm" wire:click="dismiss('{{ $payment->ulid }}')">{{ __('apple_pay.dismiss') }}</x-button>
                </div>
            </form>
        @empty
            <p class="text-sm text-ink-muted">{{ __('apple_pay.pending_empty') }}</p>
        @endforelse
    </x-card>

    <x-card class="flex flex-col gap-4">
        <div class="flex flex-col gap-1">
            <h2 class="text-lg">{{ __('apple_pay.link_heading') }}</h2>
            <p class="text-sm text-ink-secondary">{{ __('apple_pay.link_text') }}</p>
        </div>
        <div><x-button wire:click="createLink">{{ __('apple_pay.create_link') }}</x-button></div>
    </x-card>

    @if ($token)
        <x-card class="flex flex-col gap-4" x-data="{ copied: null }">
            <x-alert tone="warning" :title="__('apple_pay.copy_now')">{{ __('apple_pay.copy_now_text') }}</x-alert>

            @foreach (['url' => $url, 'header' => 'Bearer '.$token] as $field => $value)
                <div wire:key="link-{{ $field }}" class="flex flex-col gap-1.5">
                    <span class="text-sm font-bold text-ink">{{ __('apple_pay.'.$field) }}</span>
                    <div class="flex flex-wrap items-center gap-2">
                        <code dir="ltr" x-ref="{{ $field }}" class="min-w-0 flex-1 break-all rounded-xl bg-raised p-3 text-sm">{{ $value }}</code>
                        <x-button variant="secondary" size="sm" x-on:click="navigator.clipboard.writeText($refs.{{ $field }}.textContent); copied = '{{ $field }}'; setTimeout(() => copied = null, 2000)">
                            <span x-show="copied !== '{{ $field }}'">{{ __('apple_pay.copy') }}</span>
                            <span x-show="copied === '{{ $field }}'" x-cloak>{{ __('apple_pay.copied') }}</span>
                        </x-button>
                    </div>
                </div>
            @endforeach
        </x-card>
    @endif

    <x-card class="flex flex-col gap-3">
        <h2 class="text-lg">{{ __('apple_pay.steps_heading') }}</h2>
        <ol class="flex list-decimal flex-col gap-2 ps-5 text-sm leading-relaxed text-ink-body">
            @foreach (__('apple_pay.steps') as $step)
                <li>{{ $step }}</li>
            @endforeach
        </ol>
        <p class="text-sm text-ink-muted">
            {{ __('apple_pay.revoke_text') }}
            <a href="{{ route('settings.security') }}" wire:navigate.hover class="font-bold text-ink underline">{{ __('settings.security') }}</a>.
        </p>
    </x-card>
</div>
