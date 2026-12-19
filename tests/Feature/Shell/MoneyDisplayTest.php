<?php

use Brick\Money\Money;
use Illuminate\Support\Facades\Blade;

it('keeps digits left to right and shows the currency in Arabic', function () {
    app()->setLocale('ar');

    $html = Blade::render('<x-money :money="$money" show-plus />', ['money' => Money::of('1250.75', 'EGP')]);

    expect($html)->toContain('dir="ltr"')
        ->toContain('+1,250.75')
        ->toContain('ج.م')
        ->toContain('text-positive');
});

it('shows the minus sign and the English currency label', function () {
    app()->setLocale('en');

    $html = Blade::render('<x-money :money="$money" />', ['money' => Money::of('-2340.5', 'USD')]);

    expect($html)->toContain('−2,340.50')->toContain('USD')->not->toContain('text-positive');
});

it('respects currencies without minor units', function () {
    $html = Blade::render('<x-money :money="$money" />', ['money' => Money::of('1500', 'JPY')]);

    expect($html)->toContain('1,500<');
});
