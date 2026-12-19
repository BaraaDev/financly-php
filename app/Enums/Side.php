<?php

namespace App\Enums;

enum Side: string
{
    case Debit = 'debit';
    case Credit = 'credit';

    public function label(): string
    {
        return __('enums.side.'.$this->value);
    }

    public function opposite(): self
    {
        return $this === self::Debit ? self::Credit : self::Debit;
    }
}
