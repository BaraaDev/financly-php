<?php

namespace App\Enums;

enum InterestMethod: string
{
    case Simple = 'simple';
    case ReducingBalance = 'reducing_balance';

    public function label(): string
    {
        return __('enums.interest_method.'.$this->value);
    }
}
