<?php

namespace App\Http\Resources;

use Brick\Money\Money;

/**
 * The API shape of an amount: {"amount": "1240.00", "amount_minor": 124000, "currency": "EGP"} (specs/004 contracts/api-v1.md).
 */
final class MoneyJson
{
    /**
     * @return array{amount: string, amount_minor: int, currency: string}|null
     */
    public static function of(?Money $money): ?array
    {
        if ($money === null) {
            return null;
        }

        return [
            'amount' => (string) $money->getAmount(),
            'amount_minor' => $money->getMinorAmount()->toInt(),
            'currency' => $money->getCurrency()->getCurrencyCode(),
        ];
    }
}
