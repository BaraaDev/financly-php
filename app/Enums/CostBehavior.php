<?php

namespace App\Enums;

enum CostBehavior: string
{
    case Fixed = 'fixed';
    case Variable = 'variable';

    public function label(): string
    {
        return __('enums.cost_behavior.'.$this->value);
    }
}
