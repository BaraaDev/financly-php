<?php

use App\Models\ExchangeRate;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
});

it('lists accounts with balances and the available total', function () {
    $workspace = Workspace::factory()->personal()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('47.67', '2026-10-29')->create();
    MoneyAccount::factory()->for($workspace)->bank()->withOpeningBalance('96420')->create();
    $usd = MoneyAccount::factory()->for($workspace)->bank()->inCurrency('USD')->withOpeningBalance('1200')->openedOn('2026-10-29')->create();
    $sar = MoneyAccount::factory()->for($workspace)->cash()->inCurrency('SAR')->create();
    MoneyAccount::factory()->for($workspace)->cash()->archived()->create();
    Sanctum::actingAs($workspace->owner);

    $response = $this->getJson("/api/v1/workspaces/{$workspace->ulid}/money-accounts")->assertOk()->assertJsonCount(3, 'data');

    $dollar = collect($response->json('data'))->firstWhere('id', $usd->ulid);

    expect($dollar['balance'])->toBe(['amount' => '1200.00', 'amount_minor' => 120000, 'currency' => 'USD'])
        ->and($dollar['base_value']['amount'])->toBe('57204.00')
        ->and($dollar['rate'])->toBe(['value' => '47.6700000000', 'effective_on' => '2026-10-29'])
        ->and($response->json('meta.available.amount'))->toBe('153624.00')
        ->and($response->json('meta.excluded_for_missing_rate'))->toBe([$sar->ulid]);

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/money-accounts?archived=1")->assertJsonCount(1, 'data');
});

it('creates, updates, archives and restores accounts', function () {
    $workspace = Workspace::factory()->personal()->create();
    Sanctum::actingAs($workspace->owner);
    $base = "/api/v1/workspaces/{$workspace->ulid}/money-accounts";

    $id = $this->postJson($base, ['kind' => 'bank', 'name' => 'CIB', 'currency' => 'EGP', 'opening_balance' => '58000.00'])
        ->assertCreated()
        ->assertJsonPath('balance.amount', '58000.00')
        ->json('id');

    $this->patchJson("{$base}/{$id}", ['name' => 'CIB · ادخار', 'low_balance' => '5000'])
        ->assertOk()
        ->assertJsonPath('name', 'CIB · ادخار')
        ->assertJsonPath('low_balance.amount', '5000.00');

    $this->postJson("{$base}/{$id}/archive")
        ->assertStatus(422)
        ->assertJsonPath('code', 'non_zero_balance')
        ->assertJsonPath('balance.amount', '58000.00');

    $this->postJson("{$base}/{$id}/archive", ['confirm_non_zero' => true])->assertOk()->assertJsonPath('archived', true);
    $this->postJson("{$base}/{$id}/restore")->assertOk()->assertJsonPath('archived', false);
});

it('validates new accounts', function () {
    $workspace = Workspace::factory()->personal()->create();
    Sanctum::actingAs($workspace->owner);

    $this->postJson("/api/v1/workspaces/{$workspace->ulid}/money-accounts", ['kind' => 'gold', 'name' => '', 'currency' => 'XXX', 'opening_balance' => '1.234'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['kind', 'name', 'currency']);
});

it('requires a token, membership and permission', function () {
    $workspace = Workspace::factory()->personal()->create();

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/money-accounts")->assertUnauthorized();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/money-accounts")->assertNotFound();
});
