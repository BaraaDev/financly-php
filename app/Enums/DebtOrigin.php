<?php

namespace App\Enums;

enum DebtOrigin: string
{
    case AccountMovement = 'account_movement';
    case ExistingBalance = 'existing_balance';

    public function label(): string
    {
        return __('enums.debt_origin.'.$this->value);
    }
}
