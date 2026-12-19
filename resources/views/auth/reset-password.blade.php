<x-layouts::guest :title="__('auth_ui.reset_title')">
    <h1 class="text-[30px] font-light">{{ __('auth_ui.reset_title') }}</h1>

    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-input :label="__('auth_ui.email')" name="email" type="email" :value="old('email', $request->email)" required dir="ltr" />
        <x-input :label="__('auth_ui.password')" name="password" type="password" autocomplete="new-password" :hint="__('auth_ui.password_hint')" required autofocus />
        <x-input :label="__('auth_ui.password_confirmation')" name="password_confirmation" type="password" autocomplete="new-password" required />
        <x-button type="submit" size="lg">{{ __('auth_ui.reset_submit') }}</x-button>
    </form>
</x-layouts::guest>
