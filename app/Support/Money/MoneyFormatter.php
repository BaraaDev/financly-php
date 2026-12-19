<?php

namespace App\Support\Money;

use App\Models\Currency;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Context\CustomContext;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Formats money with Latin digits and grouping in both languages, so digit order never flips (FR-024).
 */
class MoneyFormatter
{
    /**
     * "1,250.75" — the number only, without sign handling or currency.
     */
    public static function number(Money $money): string
    {
        $amount = $money->getAmount()->abs();
        [$integer, $fraction] = array_pad(explode('.', (string) $amount), 2, '');

        $grouped = strrev(implode(',', str_split(strrev($integer), 3)));

        return $fraction === '' ? $grouped : "{$grouped}.{$fraction}";
    }

    /**
     * "1,251" — rounded to whole units for headline figures (artboards 04 and 28), without sign or currency.
     */
    public static function whole(Money $money): string
    {
        $rounded = Money::of($money->getAmount()->toScale(0, RoundingMode::HalfEven), $money->getCurrency(), new CustomContext(0));

        return self::number($rounded);
    }

    /**
     * "−1,251" or "+1,251": whole units with a sign.
     */
    public static function wholeSigned(Money $money, bool $showPlus = false): string
    {
        $sign = match (true) {
            $money->isNegative() => '−',
            $showPlus && $money->isPositive() => '+',
            default => '',
        };

        return $sign.self::whole($money);
    }

    /**
     * "47.67" — an exchange rate without trailing zeros.
     */
    public static function rate(BigDecimal $rate): string
    {
        $text = (string) $rate;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    /**
     * "−1,250.75" for negatives, "+1,250.75" when a sign is requested for positives.
     */
    public static function signed(Money $money, bool $showPlus = false): string
    {
        $sign = match (true) {
            $money->isNegative() => '−',
            $showPlus && $money->isPositive() => '+',
            default => '',
        };

        return $sign.self::number($money);
    }

    /**
     * The currency label in the current language: "ج.م" or "EGP".
     */
    public static function currencyLabel(string $code): string
    {
        return self::currency($code)?->symbol() ?? $code;
    }

    /**
     * A currency by its code. The whole short list is read once per request, so labels never cost a query each.
     */
    public static function currency(string $code): ?Currency
    {
        return once(fn (): Collection => Currency::query()->get()->keyBy('code'))->get($code);
    }
}
