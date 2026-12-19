<?php

namespace App\Ledger\Exceptions;

class PartyRequired extends LedgerException
{
    public static function for(string $accountName): self
    {
        return new self(__('ledger.errors.party_required', ['account' => $accountName]));
    }
}
