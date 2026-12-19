<x-layouts::guest :title="__('auth_ui.confirm_title')">
    <div class="flex flex-col gap-2">
        <h1 class="text-[30px] font-light">{{ __('auth_ui.confirm_title') }}</h1>
        <p class="leading-relaxed text-ink-secondary">{{ __('auth_ui.confirm_text') }}</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="flex flex-col gap-4">
        @csrf
        <x-input :label="__('auth_ui.password')" name="password" type="password" autocomplete="current-password" required autofocus />
        <x-button type="submit" size="lg">{{ __('auth_ui.confirm') }}</x-button>
    </form>
</x-layouts::guest>
