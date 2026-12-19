{{-- "Personal loan · 6 installments" or "Bank · 18% yearly interest" under the party name. --}}
@php
    $parts = [$debt->title];

    if ($debt->hasInterest()) {
        $parts[] = $debt->interest_model === \App\Enums\InterestModel::Rate
            ? __('debts.show.interest_pill', ['rate' => rtrim(rtrim((string) $debt->interest_rate, '0'), '.')]).' '.$debt->rate_period?->label()
            : __('debts.show.interest_fixed_pill');
    } elseif ($debt->installments->count() > 1) {
        $parts[] = trans_choice('debts.installments_count', $debt->installments->count());
    }
@endphp
{{ implode(' · ', $parts) }}
