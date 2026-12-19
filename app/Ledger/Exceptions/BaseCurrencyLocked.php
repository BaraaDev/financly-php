<?php

namespace App\Ledger\Exceptions;

class BaseCurrencyLocked extends LedgerException
{
    public function __construct()
    {
        parent::__construct(__('ledger.errors.base_currency_locked'));
    }
}
