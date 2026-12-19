{{-- The status of a debt as drawn in artboards 27 and 17: overdue days, days to the next installment, or the derived status. --}}
@php
    use App\Enums\DebtStatus;

    $today = \App\Support\Finance\Clock::today();
    $status = $debt->status($today);
    $next = $debt->nextInstallment();
    $daysToNext = $next ? \App\Support\Finance\Clock::daysBetween($today, $next->due_on) : null;
@endphp
@if ($status === DebtStatus::Overdue)
    <x-pill tone="danger" icon="alert">{{ trans_choice('debts.late_days', $debt->daysOverdue($today), ['days' => $debt->daysOverdue($today)]) }}</x-pill>
@elseif ($status === DebtStatus::Paid)
    <x-pill tone="positive" icon="check">{{ $status->label() }}</x-pill>
@elseif (in_array($status, [DebtStatus::WrittenOff, DebtStatus::Settled], true))
    <x-pill>{{ $status->label() }}</x-pill>
@elseif ($daysToNext === 0)
    <x-pill tone="warning">{{ __('debts.due_today') }}</x-pill>
@elseif ($daysToNext !== null && $daysToNext > 0 && $daysToNext <= \App\Models\Debt::DUE_SOON_DAYS)
    <x-pill tone="warning">{{ trans_choice('debts.due_in_days', $daysToNext, ['days' => $daysToNext]) }}</x-pill>
@elseif ($status === DebtStatus::PartiallyPaid)
    <x-pill tone="info">{{ $status->label() }}</x-pill>
@else
    <x-pill>{{ $status->label() }}</x-pill>
@endif
