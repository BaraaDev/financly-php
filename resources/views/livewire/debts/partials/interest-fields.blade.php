{{-- Interest model, rate, period and method, shared by the debt form and the reschedule dialog. --}}
<div class="flex flex-col gap-3">
    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('debts.form.interest') }}">
        @foreach ($models as $model)
            <x-filter-chip :active="$interestModel === $model->value" wire:click="$set('{{ $prefix }}interest_model', '{{ $model->value }}')" wire:key="interest-{{ $model->value }}">{{ $model->label() }}</x-filter-chip>
        @endforeach
    </div>
    @if ($interestModel === 'rate')
        <div class="grid gap-3 sm:grid-cols-3">
            <x-input name="{{ $prefix }}interest_rate" :label="__('debts.form.interest_rate')" wire:model.live.debounce.400ms="{{ $prefix }}interest_rate" inputmode="decimal" dir="ltr" />
            <x-select name="{{ $prefix }}rate_period" :label="__('debts.form.rate_period')" wire:model.live="{{ $prefix }}rate_period">
                @foreach ($periods as $period)
                    <option value="{{ $period->value }}">{{ $period->label() }}</option>
                @endforeach
            </x-select>
            <x-select name="{{ $prefix }}interest_method" :label="__('debts.form.interest_method')" wire:model.live="{{ $prefix }}interest_method">
                @foreach ($methods as $method)
                    <option value="{{ $method->value }}">{{ $method->label() }}</option>
                @endforeach
            </x-select>
        </div>
    @elseif ($interestModel === 'fixed_amount')
        <x-input name="{{ $prefix }}interest_amount" :label="__('debts.form.interest_amount')" wire:model.live.debounce.400ms="{{ $prefix }}interest_amount" inputmode="decimal" dir="ltr" />
    @endif
</div>
