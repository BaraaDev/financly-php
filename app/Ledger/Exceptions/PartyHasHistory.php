<?php

namespace App\Ledger\Exceptions;

class PartyHasHistory extends LedgerException
{
    public function __construct()
    {
        parent::__construct(__('ledger.errors.party_has_history'));
    }
}
