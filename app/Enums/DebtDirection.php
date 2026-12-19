<?php

namespace App\Enums;

enum DebtDirection: string
{
    case OwedToMe = 'owed_to_me';
    case IOwe = 'i_owe';

    public function label(): string
    {
        return __('enums.debt_direction.'.$this->value);
    }

    public function isOwedToMe(): bool
    {
        return $this === self::OwedToMe;
    }
}
