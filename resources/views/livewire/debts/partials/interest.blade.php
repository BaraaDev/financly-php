{{-- "18% interest · yearly · reducing balance" or "Fixed interest". --}}
@if ($debt->interest_model === \App\Enums\InterestModel::Rate)
    {{ __('debts.show.interest_pill', ['rate' => rtrim(rtrim((string) $debt->interest_rate, '0'), '.')]) }} · {{ $debt->rate_period?->label() }} · {{ $debt->interest_method?->label() }}
@else
    {{ __('debts.show.interest_fixed_pill') }}
@endif
