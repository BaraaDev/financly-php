<div class="mx-auto flex w-full max-w-lg flex-col gap-5">
    <x-card>
        @if ($invitation === null || $invitation->invitationHasExpired())
            <x-empty-state :title="__('members.invitation_expired')" icon="M12 8v4l3 2M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18z">
                {{ __('members.invitation_expired_text') }}
            </x-empty-state>
        @else
            <div class="flex flex-col gap-4">
                <h1 class="text-2xl font-light">{{ __('members.invitation_heading', ['workspace' => $invitation->workspace->name]) }}</h1>
                <p class="leading-relaxed text-ink-secondary">{{ __('members.invitation_body', ['inviter' => $invitation->inviter?->name, 'workspace' => $invitation->workspace->name, 'role' => __('enums.role.'.$invitation->role)]) }}</p>
                @error('invitation') <x-alert tone="danger">{{ $message }}</x-alert> @enderror
                <x-button wire:click="accept" size="lg">{{ __('members.invitation_button') }}</x-button>
            </div>
        @endif
    </x-card>
</div>
