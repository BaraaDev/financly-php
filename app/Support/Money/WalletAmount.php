<?php

namespace App\Support\Money;

use App\Models\Currency;
use Illuminate\Support\Collection;

/**
 * An amount as the iPhone's Wallet writes it: "EGP 1,250.00", "$4.50" or "١٥٠٫٠٠ ج.م.".
 * The digits, the separators and the place of the currency all follow the phone's language and region.
 */
final readonly class WalletAmount
{
    /**
     * Arabic and Persian digits and separators, as Latin ones.
     */
    private const LATIN = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٫' => '.', '٬' => ',',
    ];

    /**
     * Spellings of a currency that are neither its code nor one of its symbols.
     */
    private const ALIASES = ['US$' => 'USD', 'E£' => 'EGP', 'LE' => 'EGP'];

    /**
     * Characters that only steer the direction of the text.
     */
    private const DIRECTION_MARKS = '\x{061C}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}';

    /**
     * Longer numbers than "999999999999.99" are not payments, and would not fit the amount column.
     */
    private const LONGEST_NUMBER = 15;

    /**
     * @param  string  $number  The amount as a plain decimal, such as "1250.00".
     * @param  string|null  $currency  The code of the currency the text names, when it names one the app knows.
     */
    private function __construct(
        public string $number,
        public ?string $currency,
    ) {}

    /**
     * Read the text, or return null when it holds no number.
     * The fallback currency decides how many decimals to expect when the text names no currency.
     */
    public static function parse(string $text, string $fallbackCurrency): ?self
    {
        $text = strtr($text, self::LATIN);
        $currencies = Currency::query()->get();
        $currency = self::currencyNamedIn($text, $currencies);

        // A space or an apostrophe between two digits groups thousands: "1 250,00", "1'250.00".
        $compact = (string) preg_replace('/(?<=\d)[\s\'’](?=\d)/u', '', $text);

        if (preg_match('/\d+(?:[.,]\d+)*/', $compact, $match) !== 1) {
            return null;
        }

        $minorUnit = $currencies->firstWhere('code', $currency ?? $fallbackCurrency)?->minor_unit ?? 2;
        $number = self::plain($match[0], $minorUnit);

        return strlen($number) <= self::LONGEST_NUMBER ? new self($number, $currency) : null;
    }

    /**
     * The currency whose code, symbol or alias is all the text holds besides the number.
     *
     * @param  Collection<int, Currency>  $currencies
     */
    private static function currencyNamedIn(string $text, Collection $currencies): ?string
    {
        $label = self::bare((string) preg_replace('/[\d\s,\'’+\-'.self::DIRECTION_MARKS.']/u', '', $text));

        if ($label === '') {
            return null;
        }

        return self::ALIASES[$label] ?? $currencies->first(
            fn (Currency $currency): bool => in_array($label, [$currency->code, self::bare($currency->symbol_ar), self::bare($currency->symbol_en)], true)
        )?->code;
    }

    /**
     * A currency label without dots and in capitals, so "ج.م." equals "ج.م" and "egp" equals "EGP".
     */
    private static function bare(string $label): string
    {
        return mb_strtoupper(str_replace('.', '', $label));
    }

    /**
     * "1,250.00", "1.250,00" and "1250,00" all become "1250.00".
     * A lone separator before exactly three digits groups thousands, unless the currency has three decimals.
     */
    private static function plain(string $number, int $minorUnit): string
    {
        $decimals = strcspn(strrev($number), '.,');

        if ($decimals === strlen($number)) {
            return $number;
        }

        $separator = $number[strlen($number) - $decimals - 1];
        $usesBoth = str_contains($number, '.') && str_contains($number, ',');
        $groupsThousands = substr_count($number, $separator) > 1 || ($decimals === 3 && $minorUnit !== 3);

        if (! $usesBoth && $groupsThousands) {
            return str_replace(['.', ','], '', $number);
        }

        return str_replace(['.', ','], '', substr($number, 0, -$decimals - 1)).'.'.substr($number, -$decimals);
    }
}
