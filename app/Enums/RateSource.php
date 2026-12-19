<?php

namespace App\Enums;

enum RateSource: string
{
    case Manual = 'manual';
    case Automatic = 'automatic';

    public function label(): string
    {
        return __('enums.rate_source.'.$this->value);
    }
}
