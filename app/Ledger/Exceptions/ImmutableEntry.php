<?php

namespace App\Ledger\Exceptions;

class ImmutableEntry extends LedgerException
{
    public function __construct()
    {
        parent::__construct(__('ledger.errors.immutable'));
    }
}
