<?php

namespace App\Enums;

enum DebtPaymentKind: string
{
    case Payment = 'payment';
    case Forgiveness = 'forgiveness';
    case WriteOff = 'write_off';

    public function label(): string
    {
        return __('enums.debt_payment_kind.'.$this->value);
    }
}
