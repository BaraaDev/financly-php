{{-- A round initial for a party; the colour follows the debt's state so overdue debts stand out (artboard 27). --}}
@php
    $tone = match (true) {
        $debt->status() === \App\Enums\DebtStatus::Overdue => 'bg-danger-bg text-danger',
        $debt->direction === \App\Enums\DebtDirection::IOwe => 'bg-raised text-ink',
        default => 'bg-info-bg text-info',
    };
@endphp
<span @class(['flex shrink-0 items-center justify-center rounded-full font-bold', $size ?? 'size-11 text-lg', $tone]) aria-hidden="true">{{ mb_substr($debt->party->name, 0, 1) }}</span>
