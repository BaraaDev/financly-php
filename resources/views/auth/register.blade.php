<x-layouts::guest :title="__('auth_ui.create_account')">
    <div class="flex flex-col gap-2">
        <h1 class="text-[32px] font-light">{{ __('auth_ui.create_account_title') }}</h1>
        <p class="leading-relaxed text-ink-secondary">{{ __('auth_ui.create_account_text') }}</p>
    </div>

    @include('auth._tabs', ['active' => 'register'])

    <form method="POST" action="{{ route('register') }}" class="flex flex-col gap-4">
        @csrf
        <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
        <x-input :label="__('auth_ui.name')" name="name" :value="old('name')" autocomplete="name" required autofocus />
        <x-input :label="__('auth_ui.email')" name="email" type="email" :value="old('email')" autocomplete="email" required dir="ltr" />
        <x-input :label="__('auth_ui.password')" name="password" type="password" autocomplete="new-password" :hint="__('auth_ui.password_hint')" required />
        <x-input :label="__('auth_ui.password_confirmation')" name="password_confirmation" type="password" autocomplete="new-password" required />
        <x-select :label="__('auth_ui.base_currency')" name="base_currency">
            @foreach (\App\Models\Currency::query()->orderByRaw("code = 'EGP' desc")->orderBy('code')->get() as $currency)
                <option value="{{ $currency->code }}" @selected(old('base_currency', 'EGP') === $currency->code)>{{ $currency->name() }} ({{ $currency->code }})</option>
            @endforeach
        </x-select>
        <x-button type="submit" size="lg">{{ __('auth_ui.create_account') }}</x-button>
    </form>
</x-layouts::guest>
