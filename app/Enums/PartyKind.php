<?php

namespace App\Enums;

enum PartyKind: string
{
    case Person = 'person';
    case Organization = 'organization';

    public function label(): string
    {
        return __('enums.party_kind.'.$this->value);
    }
}
