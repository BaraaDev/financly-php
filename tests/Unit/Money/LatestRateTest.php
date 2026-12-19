<?php

use App\Models\ExchangeRate;
use App\Models\Workspace;
use App\Support\Money\ExchangeRates;
use Carbon\CarbonImmutable;

it('returns the most recent direct rate on or before the date with its day', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-25')->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('47.67', '2026-10-28')->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('49.00', '2026-11-02')->create();

    $rate = app(ExchangeRates::class)->latestOnOrBefore($workspace, 'USD', 'EGP', CarbonImmutable::parse('2026-10-30'));

    expect((string) $rate->rate)->toBe('47.6700000000')
        ->and($rate->effectiveOn->toDateString())->toBe('2026-10-28');
});

it('falls back to the inverse pair', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->create(['from_currency' => 'EGP', 'to_currency' => 'USD', 'rate' => '0.02', 'effective_on' => '2026-10-20']);

    $rate = app(ExchangeRates::class)->latestOnOrBefore($workspace, 'USD', 'EGP', CarbonImmutable::parse('2026-10-30'));

    expect((string) $rate->rate)->toBe('50.0000000000')
        ->and($rate->effectiveOn->toDateString())->toBe('2026-10-20');
});

it('returns nothing when no rate exists on or before the date', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('49.00', '2026-11-02')->create();

    expect(app(ExchangeRates::class)->latestOnOrBefore($workspace, 'USD', 'EGP', CarbonImmutable::parse('2026-10-30')))->toBeNull();
});

it('uses rate 1 for the same currency', function () {
    $workspace = Workspace::factory()->personal()->create();

    expect((string) app(ExchangeRates::class)->latestOnOrBefore($workspace, 'EGP', 'EGP', CarbonImmutable::parse('2026-10-30'))->rate)->toBe('1');
});
