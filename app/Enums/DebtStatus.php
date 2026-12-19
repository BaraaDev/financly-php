<?php

namespace App\Enums;

enum DebtStatus: string
{
    case Scheduled = 'scheduled';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case WrittenOff = 'written_off';
    case Settled = 'settled';

    public function label(): string
    {
        return __('enums.debt_status.'.$this->value);
    }
}
