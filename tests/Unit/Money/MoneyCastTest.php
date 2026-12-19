<?php

use App\Casts\MoneyCast;
use Brick\Money\Money;
use Illuminate\Database\Eloquent\Model;

function moneyCastModel(): Model
{
    return new class extends Model {};
}

it('stores money as exact minor units with its currency', function (string $amount, string $currency, int $minor) {
    $cast = new MoneyCast('amount_minor', 'currency');

    $stored = $cast->set(moneyCastModel(), 'amount', Money::of($amount, $currency), []);

    expect($stored)->toBe(['amount_minor' => $minor, 'currency' => $currency]);

    $read = $cast->get(moneyCastModel(), 'amount', null, $stored);

    expect($read->isEqualTo(Money::of($amount, $currency)))->toBeTrue()
        ->and((string) $read->getAmount())->toBe(Money::of($amount, $currency)->getAmount()->__toString());
})->with([
    'EGP with two decimals' => ['1250.75', 'EGP', 125075],
    'JPY without decimals' => ['1250', 'JPY', 1250],
    'KWD with three decimals' => ['12.345', 'KWD', 12345],
]);

it('returns null when the amount column is empty', function () {
    $cast = new MoneyCast('amount_minor', 'currency');

    expect($cast->get(moneyCastModel(), 'amount', null, ['amount_minor' => null, 'currency' => 'EGP']))->toBeNull();
});

it('refuses values that are not Money', function () {
    (new MoneyCast('amount_minor'))->set(moneyCastModel(), 'amount', 12.5, []);
})->throws(InvalidArgumentException::class);
