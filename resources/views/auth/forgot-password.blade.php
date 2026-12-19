<x-layouts::guest :title="__('auth_ui.forgot_title')">
    <div class="flex flex-col gap-2">
        <h1 class="text-[30px] font-light">{{ __('auth_ui.forgot_title') }}</h1>
        <p class="leading-relaxed text-ink-secondary">{{ __('auth_ui.forgot_text') }}</p>
    </div>

    @if (session('status'))
        <x-alert tone="positive">{{ session('status') }}</x-alert>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4">
        @csrf
        <x-input :label="__('auth_ui.email')" name="email" type="email" :value="old('email')" required autofocus dir="ltr" />
        <x-button type="submit" size="lg">{{ __('auth_ui.send_link') }}</x-button>
    </form>

    <a href="{{ route('login') }}" class="text-sm font-bold text-positive">{{ __('auth_ui.back_to_sign_in') }}</a>
</x-layouts::guest>
