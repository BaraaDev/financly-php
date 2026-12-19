<?php

namespace App\Exceptions;

use App\Support\Money\MoneyFormatter;
use Brick\Money\Money;
use RuntimeException;

/**
 * Archiving an account that still holds money needs an explicit confirmation (spec edge case).
 */
class NonZeroBalance extends RuntimeException
{
    public function __construct(public readonly Money $balance)
    {
        parent::__construct(__('accounts.errors.non_zero_balance', [
            'balance' => MoneyFormatter::signed($balance).' '.$balance->getCurrency()->getCurrencyCode(),
        ]));
    }
}
