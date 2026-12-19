<div class="mx-auto flex w-full max-w-2xl flex-col gap-6">
    <div class="flex flex-col gap-2">
        <h1 class="text-[30px] font-light">{{ $welcome ? __('workspaces.welcome_title') : __('workspaces.create_title') }}</h1>
        <p class="leading-relaxed text-ink-secondary">{{ __('workspaces.create_text') }}</p>
    </div>

    <x-card class="flex flex-col gap-6">
        <form wire:submit="save" class="flex flex-col gap-6">
            <fieldset class="flex flex-col gap-2.5">
                <legend class="pb-2.5 text-sm font-bold">{{ __('workspaces.step_type') }}</legend>
                <div class="grid gap-2.5 sm:grid-cols-3">
                    @foreach (\App\Enums\WorkspaceType::cases() as $case)
                        @php($disabled = $case === \App\Enums\WorkspaceType::Personal && $this->hasPersonalWorkspace())
                        <label @class([
                            'flex cursor-pointer flex-col gap-2 rounded-xl border p-4',
                            'border-2 border-brand bg-positive-bg' => $type === $case->value,
                            'border-line bg-surface' => $type !== $case->value,
                            'cursor-not-allowed opacity-50' => $disabled,
                        ])>
                            <input type="radio" wire:model.live="type" value="{{ $case->value }}" class="sr-only" @disabled($disabled)>
                            <span class="size-2.5 rounded-full" style="background: {{ $case->color() }}"></span>
                            <span class="font-bold">{{ $case->label() }}</span>
                            <span class="text-xs text-ink-muted">{{ __('workspaces.type_hint.'.$case->value) }}</span>
                        </label>
                    @endforeach
                </div>
                @error('type') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('workspaces.name')" name="name" wire:model="name" :placeholder="__('workspaces.name_placeholder.'.$type)" />
                <x-select :label="__('auth_ui.base_currency')" name="base_currency" wire:model="base_currency">
                    @foreach ($this->currencies as $currency)
                        <option value="{{ $currency->code }}">{{ $currency->name() }} ({{ $currency->code }})</option>
                    @endforeach
                </x-select>
            </div>

            <x-alert tone="info">{{ __('workspaces.currency_lock_note') }}</x-alert>

            <div class="flex justify-end">
                <x-button type="submit" size="lg">{{ __('workspaces.create_submit') }}</x-button>
            </div>
        </form>
    </x-card>
</div>
