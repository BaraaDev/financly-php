<?php

namespace App\Ledger\Exceptions;

class InvalidPostingAccount extends LedgerException
{
    public function __construct(string $message, public readonly string $account = '')
    {
        parent::__construct($message);
    }

    public static function for(string $accountName): self
    {
        return new self(__('ledger.errors.invalid_account', ['account' => $accountName]), $accountName);
    }
}
