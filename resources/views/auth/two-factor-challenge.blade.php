<x-layouts::guest :title="__('auth_ui.two_factor_title')">
    <div x-data="{ recovery: @js($errors->has('recovery_code')) }" class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <h1 class="text-[30px] font-light">{{ __('auth_ui.two_factor_title') }}</h1>
            <p class="leading-relaxed text-ink-secondary">{{ __('auth_ui.two_factor_text') }}</p>
        </div>

        <form method="POST" action="{{ url('/two-factor-challenge') }}" class="flex flex-col gap-4">
            @csrf
            <div x-show="! recovery">
                <x-input :label="__('auth_ui.two_factor_code')" name="code" inputmode="numeric" autocomplete="one-time-code" dir="ltr" autofocus />
            </div>
            <div x-show="recovery" x-cloak>
                <x-input :label="__('auth_ui.recovery_code')" name="recovery_code" autocomplete="one-time-code" dir="ltr" />
            </div>
            <x-button type="submit" size="lg">{{ __('auth_ui.continue') }}</x-button>
        </form>

        <button type="button" class="self-start text-sm font-bold text-positive" x-on:click="recovery = ! recovery"
            x-text="recovery ? @js(__('auth_ui.two_factor_use_code')) : @js(__('auth_ui.two_factor_use_recovery'))">{{ __('auth_ui.two_factor_use_recovery') }}</button>
    </div>
</x-layouts::guest>
