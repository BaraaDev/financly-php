<?php

namespace App\Ledger\Exceptions;

use App\Models\FinancialPeriod;

class PeriodClosed extends LedgerException
{
    public function __construct(
        string $message,
        public readonly string $period = '',
        public readonly string $reopeners = '',
    ) {
        parent::__construct($message);
    }

    public static function for(FinancialPeriod $period, string $reopeners): self
    {
        return new self(
            __('ledger.errors.period_closed', ['period' => $period->label(), 'people' => $reopeners]),
            $period->label(),
            $reopeners,
        );
    }
}
