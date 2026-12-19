<x-layouts::guest :title="__('auth_ui.verify_title')">
    <x-empty-state :title="__('auth_ui.verify_title')" icon="M3 6h18v12H3zM3 6l9 7 9-7">
        {{ __('auth_ui.verify_text') }}
    </x-empty-state>

    @if (session('status') === 'verification-link-sent')
        <x-alert tone="positive">{{ __('auth_ui.verify_sent') }}</x-alert>
    @endif

    <div class="flex flex-wrap gap-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-button type="submit">{{ __('auth_ui.verify_resend') }}</x-button>
        </form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button type="submit" variant="secondary">{{ __('auth_ui.sign_out') }}</x-button>
        </form>
    </div>
</x-layouts::guest>
