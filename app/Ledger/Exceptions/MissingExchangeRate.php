<?php

namespace App\Ledger\Exceptions;

class MissingExchangeRate extends LedgerException
{
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly string $date,
    ) {
        parent::__construct(__('ledger.errors.missing_rate', ['from' => $from, 'to' => $to, 'date' => $date]));
    }
}
