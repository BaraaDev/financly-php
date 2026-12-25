<div class="mx-auto flex w-full max-w-4xl flex-col gap-5">
    <h1 class="text-[30px] font-light">{{ __('settings.security') }}</h1>

    <x-card class="flex flex-col gap-4">
        <h2 class="text-lg">{{ __('settings.change_password') }}</h2>
        <form wire:submit="updatePassword" class="grid gap-4 sm:grid-cols-3">
            <x-input :label="__('settings.current_password')" name="current_password" type="password" wire:model="current_password" autocomplete="current-password" />
            <x-input :label="__('auth_ui.password')" name="password" type="password" wire:model="password" autocomplete="new-password" :hint="__('auth_ui.password_hint')" />
            <x-input :label="__('auth_ui.password_confirmation')" name="password_confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" />
            <div class="sm:col-span-3"><x-button type="submit">{{ __('settings.save') }}</x-button></div>
        </form>
    </x-card>

    <x-card class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-col gap-1">
                <h2 class="text-lg">{{ __('auth_ui.two_factor_title') }}</h2>
                <p class="text-sm text-ink-secondary">{{ __('settings.two_factor_text') }}</p>
            </div>
            @if ($user->hasTwoFactorEnabled())
                <x-pill tone="positive" icon="check">{{ __('settings.enabled') }}</x-pill>
            @endif
        </div>

        @if (! $user->two_factor_secret)
            <x-button wire:click="enableTwoFactor" class="self-start">{{ __('settings.enable_two_factor') }}</x-button>
        @elseif (! $user->hasTwoFactorEnabled())
            <div class="flex flex-wrap items-start gap-6">
                <div class="rounded-xl bg-white p-3">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <form wire:submit="confirmTwoFactor" class="flex min-w-[240px] flex-1 flex-col gap-3">
                    <p class="text-sm leading-relaxed text-ink-secondary">{{ __('settings.scan_qr') }}</p>
                    <x-input :label="__('auth_ui.two_factor_code')" name="code" wire:model="code" inputmode="numeric" autocomplete="one-time-code" dir="ltr" />
                    <x-button type="submit" class="self-start">{{ __('auth_ui.confirm') }}</x-button>
                </form>
            </div>
        @else
            @if ($showingRecoveryCodes)
                <x-alert tone="warning" :title="__('settings.recovery_codes')">{{ __('settings.recovery_codes_text') }}</x-alert>
                <ul class="grid gap-2 rounded-xl bg-raised p-4 text-sm sm:grid-cols-2" dir="ltr">
                    @foreach ($user->recoveryCodes() as $recoveryCode)
                        <li class="tabular">{{ $recoveryCode }}</li>
                    @endforeach
                </ul>
            @endif
            <div class="flex flex-wrap gap-2">
                <x-button variant="secondary" wire:click="regenerateRecoveryCodes">{{ __('settings.new_recovery_codes') }}</x-button>
                <x-button variant="danger-soft" wire:click="disableTwoFactor">{{ __('settings.disable_two_factor') }}</x-button>
            </div>
        @endif
    </x-card>

    <x-card class="flex flex-col gap-4"
        x-data="{ supported: window.passkeysSupported?.() ?? false, busy: false, error: '' }"
        x-on:register-passkey.window="busy = true; error = ''; window.registerPasskey($event.detail.name).then((added) => added && $wire.passkeyAdded()).catch((failure) => error = failure.message).finally(() => busy = false)">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-col gap-1">
                <h2 class="text-lg">{{ __('settings.passkeys') }}</h2>
                <p class="text-sm text-ink-secondary">{{ __('settings.passkeys_text') }}</p>
            </div>
            @if ($this->passkeys->isNotEmpty())
                <x-pill tone="positive" icon="check">{{ __('settings.enabled') }}</x-pill>
            @endif
        </div>

        @foreach ($this->passkeys as $passkey)
            <div wire:key="passkey-{{ $passkey->id }}" class="flex flex-wrap items-center gap-3 border-b border-subtle py-3 last:border-b-0">
                <div class="flex min-w-[200px] flex-1 flex-col gap-1">
                    <span class="font-bold">{{ $passkey->name }}</span>
                    <span class="text-sm text-ink-muted">{{ $passkey->last_used_at ? __('settings.last_used', ['time' => $passkey->last_used_at->diffForHumans()]) : __('settings.never_used') }}</span>
                </div>
                <x-button variant="danger-soft" size="sm" wire:click="deletePasskey({{ $passkey->id }})">{{ __('settings.remove_passkey') }}</x-button>
            </div>
        @endforeach

        <p x-show="! supported" x-cloak class="text-sm text-ink-muted">{{ __('settings.passkeys_unsupported') }}</p>
        <p x-show="error" x-text="error" x-cloak class="text-sm text-danger"></p>
        <x-button x-show="supported" wire:click="addPasskey" x-bind:disabled="busy" class="self-start">{{ __('settings.add_passkey') }}</x-button>
    </x-card>

    <x-card class="flex flex-col gap-2">
        <h2 class="pb-2 text-lg">{{ __('settings.sessions') }}</h2>
        @forelse ($this->sessions as $session)
            <div wire:key="session-{{ $session->id }}" class="flex flex-wrap items-center gap-3 border-b border-subtle py-3 last:border-b-0">
                <div class="flex min-w-[200px] flex-1 flex-col gap-1">
                    <span class="font-bold">{{ $session->agent }}
                        @if ($session->current)
                            <x-pill>{{ __('settings.this_device') }}</x-pill>
                        @endif
                    </span>
                    <span class="text-sm text-ink-muted"><span dir="ltr">{{ $session->ip_address }}</span> · {{ $session->last_active }}</span>
                </div>
                @unless ($session->current)
                    <x-button variant="secondary" size="sm" wire:click="endSession('{{ $session->id }}')">{{ __('settings.end_session') }}</x-button>
                @endunless
            </div>
        @empty
            <p class="text-sm text-ink-muted">{{ __('settings.no_sessions') }}</p>
        @endforelse
    </x-card>

    <x-card class="flex flex-col gap-2">
        <h2 class="pb-2 text-lg">{{ __('settings.devices') }}</h2>
        @forelse ($this->devices as $device)
            <div wire:key="device-{{ $device->id }}" class="flex flex-wrap items-center gap-3 border-b border-subtle py-3 last:border-b-0">
                <div class="flex min-w-[200px] flex-1 flex-col gap-1">
                    <span class="font-bold">{{ $device->name }}</span>
                    <span class="text-sm text-ink-muted">{{ $device->last_used_at ? __('settings.last_used', ['time' => $device->last_used_at->diffForHumans()]) : __('settings.never_used') }}</span>
                </div>
                <x-button variant="danger-soft" size="sm" wire:click="revokeDevice({{ $device->id }})">{{ __('settings.sign_out_device') }}</x-button>
            </div>
        @empty
            <p class="text-sm text-ink-muted">{{ __('settings.no_devices') }}</p>
        @endforelse
    </x-card>
</div>
