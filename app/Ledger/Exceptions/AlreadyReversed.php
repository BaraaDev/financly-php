<?php

namespace App\Ledger\Exceptions;

class AlreadyReversed extends LedgerException
{
    public static function make(): self
    {
        return new self(__('ledger.errors.already_reversed'));
    }
}
