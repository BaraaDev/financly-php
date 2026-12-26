<?php

namespace App\Rules;

use Brick\Math\Exception\MathException;
use Brick\Money\Exception\UnknownCurrencyException;
use Brick\Money\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A positive decimal amount whose decimals fit the currency's minor unit (FR-020).
 */
class ValidMoney implements ValidationRule
{
    public function __construct(
        private string $currency,
        private bool $allowZero = false,
    ) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) && ! is_int($value)) {
            $fail('validation.money.invalid')->translate();

            return;
        }

        $normalized = str_replace([',', ' '], '', (string) $value);

        if (preg_match('/^\d+(\.\d+)?$/', $normalized) !== 1) {
            $fail('validation.money.invalid')->translate();

            return;
        }

        try {
            $money = Money::of($normalized, $this->currency);
        } catch (UnknownCurrencyException) {
            $fail('validation.money.currency')->translate();

            return;
        } catch (MathException) {
            $fail('validation.money.decimals')->translate();

            return;
        }

        if ($money->getMinorAmount()->isGreaterThan('9007199254740991')) {
            $fail('validation.money.invalid')->translate();

            return;
        }

        if (! $this->allowZero && $money->isZero()) {
            $fail('validation.money.positive')->translate();
        }
    }
}
