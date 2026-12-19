<?php

namespace App\Enums;

enum PartyRole: string
{
    case Contact = 'contact';
    case Family = 'family';
    case Customer = 'customer';
    case Supplier = 'supplier';
    case Partner = 'partner';
    case Lender = 'lender';
    case Employee = 'employee';

    public function label(): string
    {
        return __('enums.party_role.'.$this->value);
    }
}
