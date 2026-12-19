<?php

namespace App\Enums;

enum InterestModel: string
{
    case None = 'none';
    case Rate = 'rate';
    case FixedAmount = 'fixed_amount';

    public function label(): string
    {
        return __('enums.interest_model.'.$this->value);
    }
}
