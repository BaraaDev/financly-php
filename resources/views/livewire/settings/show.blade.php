<div class="mx-auto flex w-full max-w-4xl flex-col gap-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-[30px] font-light">{{ __('settings.title') }}</h1>
        <x-button variant="secondary" :href="route('settings.security')" wire:navigate.hover>{{ __('settings.security') }}</x-button>
    </div>

    <form wire:submit="save" class="flex flex-col gap-5">
        <x-card class="flex flex-col gap-4">
            <h2 class="text-lg">{{ __('settings.profile') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('auth_ui.name')" name="name" wire:model="name" />
                <x-input :label="__('auth_ui.email')" name="email" type="email" wire:model="email" dir="ltr" :hint="__('settings.email_hint')" />
            </div>
        </x-card>

        <x-card class="flex flex-col gap-4">
            <h2 class="text-lg">{{ __('settings.display') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-select :label="__('auth_ui.language')" name="locale" wire:model="locale">
                    <option value="ar">العربية</option>
                    <option value="en">English</option>
                </x-select>
                <x-select :label="__('settings.appearance')" name="appearance" wire:model="appearance">
                    @foreach (\App\Enums\Appearance::cases() as $case)
                        <option value="{{ $case->value }}">{{ $case->label() }}</option>
                    @endforeach
                </x-select>
            </div>
            <label class="flex items-start gap-3 rounded-xl border border-line p-4">
                <input type="checkbox" wire:model="accountant_mode" class="mt-1 size-5 accent-brand">
                <span class="flex flex-col gap-1">
                    <span class="font-bold">{{ __('settings.accountant_mode') }}</span>
                    <span class="text-sm text-ink-secondary">{{ __('settings.accountant_mode_text') }}</span>
                </span>
            </label>
        </x-card>

        <div class="flex justify-end"><x-button type="submit" size="lg">{{ __('settings.save') }}</x-button></div>
    </form>

    @php($defaultWorkspace = auth()->user()->defaultWorkspace)
    @if ($defaultWorkspace && Route::has('categories.index'))
        <x-card class="flex flex-wrap items-center justify-between gap-3">
            <span class="flex flex-col gap-1">
                <span class="font-bold">{{ __('categories.title') }}</span>
                <span class="text-sm text-ink-secondary">{{ __('categories.subtitle') }}</span>
            </span>
            <x-button variant="secondary" :href="route('categories.index', $defaultWorkspace)" wire:navigate.hover>{{ __('nav.categories') }}</x-button>
        </x-card>
    @endif

    @if ($defaultWorkspace)
        <x-card class="flex flex-wrap items-center justify-between gap-3">
            <span class="flex flex-col gap-1">
                <span class="font-bold">{{ __('apple_pay.title') }}</span>
                <span class="text-sm text-ink-secondary">{{ __('apple_pay.settings_text') }}</span>
            </span>
            <x-button variant="secondary" :href="route('apple-pay.setup', $defaultWorkspace)" wire:navigate.hover>{{ __('apple_pay.set_up') }}</x-button>
        </x-card>
    @endif
</div>
