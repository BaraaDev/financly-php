<?php

namespace App\Ledger\Exceptions;

use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;

class UnbalancedEntry extends LedgerException
{
    public function __construct(public readonly Money $difference)
    {
        parent::__construct(__('ledger.errors.unbalanced', [
            'difference' => MoneyFormatter::number($difference).' '.$difference->getCurrency()->getCurrencyCode(),
        ]));
    }
}
