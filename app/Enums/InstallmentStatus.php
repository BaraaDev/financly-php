<?php

namespace App\Enums;

enum InstallmentStatus: string
{
    case Scheduled = 'scheduled';
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Forgiven = 'forgiven';
    case Rescheduled = 'rescheduled';

    public function label(): string
    {
        return __('enums.installment_status.'.$this->value);
    }
}
