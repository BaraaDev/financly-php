@php($user = auth()->user())

<div class="flex items-center gap-2">
    <form method="POST" action="{{ route('preferences.update') }}">
        @csrf
        <input type="hidden" name="locale" value="{{ $user->locale === 'ar' ? 'en' : 'ar' }}">
        <button type="submit" class="h-9 rounded-full border border-line bg-raised px-3.5 text-sm font-bold text-ink-body transition-colors hover:border-line-strong" lang="{{ $user->locale === 'ar' ? 'en' : 'ar' }}">
            {{ $user->locale === 'ar' ? 'EN' : 'ع' }}
        </button>
    </form>

    <form method="POST" action="{{ route('preferences.update') }}" x-data>
        @csrf
        <label for="appearance-toggle" class="sr-only">{{ __('settings.appearance') }}</label>
        <x-select id="appearance-toggle" name="appearance" size="sm" x-on:change="$el.form.submit()" class="w-28">
            @foreach (\App\Enums\Appearance::cases() as $appearance)
                <option value="{{ $appearance->value }}" @selected($user->appearance === $appearance)>{{ $appearance->label() }}</option>
            @endforeach
        </x-select>
    </form>
</div>
