<div>
    <x-dialog name="debt-follow-up" :title="__('debts.follow_up.title')">
        <form wire:submit="save" class="flex flex-col gap-4">
            <div class="flex flex-col gap-1.5">
                <span class="text-sm font-bold text-ink">{{ __('debts.follow_up.channel') }}</span>
                <div class="flex flex-wrap gap-2" role="radiogroup">
                    @foreach ($channels as $option)
                        <x-filter-chip :active="$channel === $option->value" wire:click="$set('channel', '{{ $option->value }}')" wire:key="channel-{{ $option->value }}">{{ $option->label() }}</x-filter-chip>
                    @endforeach
                </div>
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="follow-up-note" class="text-sm font-bold text-ink">{{ __('debts.follow_up.note') }}</label>
                <textarea id="follow-up-note" wire:model="note" rows="3" class="rounded-2xl border border-line bg-raised p-3.5 text-base"></textarea>
                @error('note') <p class="text-sm text-danger">{{ $message }}</p> @enderror
            </div>
            <x-input name="next_follow_up_on" id="follow-up-next" type="date" :label="__('debts.follow_up.next_follow_up_on')" wire:model="next_follow_up_on" />
            <div class="flex gap-2">
                <x-button type="submit">{{ __('debts.follow_up.save') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </form>
    </x-dialog>
</div>
