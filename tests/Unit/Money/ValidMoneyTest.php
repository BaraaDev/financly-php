<?php

use App\Rules\ValidMoney;
use Illuminate\Support\Facades\Validator;

function moneyIsValid(mixed $value, string $currency): bool
{
    return Validator::make(['amount' => $value], ['amount' => [new ValidMoney($currency)]])->passes();
}

it('accepts amounts that fit the currency', function (mixed $value, string $currency) {
    expect(moneyIsValid($value, $currency))->toBeTrue();
})->with([
    ['1250.75', 'EGP'],
    ['1,250.75', 'EGP'],
    ['1250', 'EGP'],
    ['12.345', 'KWD'],
    ['1500', 'JPY'],
]);

it('rejects amounts that do not fit the currency or are not positive', function (mixed $value, string $currency) {
    expect(moneyIsValid($value, $currency))->toBeFalse();
})->with([
    'too many decimals for EGP' => ['1.234', 'EGP'],
    'decimals for JPY' => ['1.5', 'JPY'],
    'zero' => ['0', 'EGP'],
    'negative' => ['-5', 'EGP'],
    'text' => ['abc', 'EGP'],
    'float type' => [12.5, 'EGP'],
    'unknown currency' => ['10', 'XXX'],
]);
