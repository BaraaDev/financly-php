<?php

namespace App\Enums;

enum RatePeriod: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function label(): string
    {
        return __('enums.rate_period.'.$this->value);
    }
}
