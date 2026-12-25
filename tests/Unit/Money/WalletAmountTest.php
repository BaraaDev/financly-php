<?php

use App\Support\Money\WalletAmount;

it('reads the number and the currency however the phone writes them', function (string $text, string $number, ?string $currency) {
    $amount = WalletAmount::parse($text, 'EGP');

    expect($amount->number)->toBe($number)
        ->and($amount->currency)->toBe($currency);
})->with([
    'code before the number' => ['EGP 1,250.00', '1250.00', 'EGP'],
    'code after the number' => ['150.00 egp', '150.00', 'EGP'],
    'Arabic digits and symbol' => ["\u{200F}١٬٢٥٠٫٥٠ ج.م.\u{200F}", '1250.50', 'EGP'],
    'dollar sign' => ['$4.50', '4.50', 'USD'],
    'US dollar sign' => ['US$10.00', '10.00', 'USD'],
    'Egyptian pound sign' => ['E£75.25', '75.25', 'EGP'],
    'comma for decimals' => ['1.250,00 €', '1250.00', 'EUR'],
    'space between thousands' => ["1\u{202F}250,00 €", '1250.00', 'EUR'],
    'thousands without decimals' => ['EGP 1,500', '1500', 'EGP'],
    'a currency with three decimals' => ['KWD 1.500', '1.500', 'KWD'],
    'no currency' => ['99.9', '99.9', null],
    'a currency the app does not know' => ['CA$12.00', '12.00', null],
]);

it('reads nothing from text without a usable number', function (string $text) {
    expect(WalletAmount::parse($text, 'EGP'))->toBeNull();
})->with([
    'no digits' => ['EGP'],
    'more digits than any payment' => ['EGP 1234567890123456.00'],
]);
