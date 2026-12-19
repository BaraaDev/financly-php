<x-layouts::guest :title="__('auth_ui.sign_in')">
    <div class="flex flex-col gap-2">
        <h1 class="text-[32px] font-light">{{ __('auth_ui.welcome_back') }}</h1>
        <p class="leading-relaxed text-ink-secondary">{{ __('auth_ui.welcome_back_text') }}</p>
    </div>

    @include('auth._tabs', ['active' => 'login'])

    @if (session('status'))
        <x-alert tone="positive">{{ session('status') }}</x-alert>
    @endif

    {{-- Users with two-step verification can type the code here and skip the separate challenge page. --}}
    <form method="POST" action="{{ route('login') }}" x-data="{ twoFactor: @js($errors->has('code')) }" class="flex flex-col gap-4">
        @csrf
        <x-input :label="__('auth_ui.email')" name="email" type="email" :value="old('email')" autocomplete="username" required autofocus dir="ltr" />
        <div class="flex flex-col gap-1.5">
            <x-input :label="__('auth_ui.password')" name="password" type="password" autocomplete="current-password" required />
            <a href="{{ route('password.request') }}" class="self-start text-sm font-bold text-positive">{{ __('auth_ui.forgot') }}</a>
        </div>
        <button type="button" x-show="! twoFactor" x-on:click="twoFactor = true; $nextTick(() => $refs.code.querySelector('input').focus())" class="flex h-11 items-center justify-center gap-2 rounded-full border border-line-strong text-sm font-bold text-ink hover:bg-raised">
            <svg class="size-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 11V8a5 5 0 0 1 10 0v3M5 11h14v10H5zM12 15v2"/></svg>
            {{ __('auth_ui.two_factor_sign_in') }}
        </button>
        <div x-show="twoFactor" x-ref="code" x-cloak>
            <x-input :label="__('auth_ui.two_factor_code')" name="code" :hint="__('auth_ui.two_factor_sign_in_hint')" autocomplete="one-time-code" dir="ltr" x-bind:disabled="! twoFactor" />
        </div>
        <label class="flex items-center gap-2.5 text-sm text-ink-body">
            <input type="checkbox" name="remember" class="size-[18px] accent-brand"> {{ __('auth_ui.remember') }}
        </label>
        <x-button type="submit" size="lg">{{ __('auth_ui.sign_in') }}</x-button>
    </form>

    <x-alert tone="info">{{ __('auth_ui.security_note') }}</x-alert>
</x-layouts::guest>
