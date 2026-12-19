@php use App\Support\Money\MoneyFormatter; @endphp

<div>
    <x-dialog name="debt-reschedule" :title="__('debts.reschedule.title')">
        <form wire:submit="save" class="flex flex-col gap-4">
            <p class="text-sm leading-relaxed text-ink-body">{{ __('debts.reschedule.text', ['amount' => MoneyFormatter::number($debt->remainingPrincipal()).' '.MoneyFormatter::currencyLabel($debt->currency)]) }}</p>
            <div class="grid gap-3 sm:grid-cols-3">
                <x-input name="installments_count" id="reschedule-count" type="number" min="1" max="360" :label="__('debts.form.installments_count')" wire:model.live="installments_count" />
                <x-select name="frequency" id="reschedule-frequency" :label="__('debts.form.frequency')" wire:model="frequency" :disabled="$installments_count <= 1">
                    @foreach ($frequencies as $frequency)
                        <option value="{{ $frequency->value }}">{{ $frequency->label() }}</option>
                    @endforeach
                </x-select>
                <x-input name="first_due_on" id="reschedule-first-due" type="date" :label="__('debts.form.first_due_on')" wire:model="first_due_on" />
            </div>
            <label class="flex items-center gap-2 text-sm font-bold">
                <input type="checkbox" wire:model.live="changeInterest" class="size-4 accent-brand">
                {{ __('debts.reschedule.change_interest') }}
            </label>
            @if ($changeInterest)
                @include('livewire.debts.partials.interest-fields', ['prefix' => '', 'interestModel' => $interest_model])
            @endif
            <div class="flex gap-2">
                <x-button type="submit">{{ __('debts.reschedule.save') }}</x-button>
                <x-button variant="secondary" x-on:click="$dispatch('close-dialog')">{{ __('debts.close.cancel') }}</x-button>
            </div>
        </form>
    </x-dialog>
</div>
