<?php

use App\Livewire\Currencies\Rates;
use App\Models\ExchangeRate;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Money\ExchangeRates;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

it('finds the rate of the day, the inverse pair, or nothing', function () {
    $workspace = Workspace::factory()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();
    $rates = app(ExchangeRates::class);
    $day = CarbonImmutable::parse('2026-10-28');

    expect((string) $rates->rateFor($workspace, 'USD', 'EGP', $day))->toBe('48.5000000000')
        ->and((string) $rates->rateFor($workspace, 'EGP', 'EGP', $day))->toBe('1')
        ->and((string) $rates->rateFor($workspace, 'EGP', 'USD', $day))->toBe('0.0206185567')
        ->and($rates->rateFor($workspace, 'USD', 'EGP', $day->addDay()))->toBeNull()
        ->and($rates->rateFor($workspace, 'SAR', 'EGP', $day))->toBeNull();
});

it('keeps rates of one workspace out of another', function () {
    $mine = Workspace::factory()->create();
    $theirs = Workspace::factory()->create();
    ExchangeRate::factory()->for($theirs)->usdToEgp('50', '2026-10-28')->create();

    expect(app(ExchangeRates::class)->rateFor($mine, 'USD', 'EGP', CarbonImmutable::parse('2026-10-28')))->toBeNull();
});

it('lets an accountant add and correct a rate, one per pair and day', function () {
    $workspace = Workspace::factory()->business()->create();
    $accountant = Membership::factory()->inWorkspace($workspace)->role('accountant')->create()->user;
    app(CurrentWorkspace::class)->set($workspace, $accountant->activeMembershipIn($workspace)->load('denials'));

    Livewire::actingAs($accountant)->test(Rates::class, ['workspace' => $workspace])
        ->set('from_currency', 'USD')
        ->set('to_currency', 'EGP')
        ->set('rate', '48.50')
        ->set('effective_on', '2026-10-28')
        ->call('save')
        ->assertHasNoErrors()
        ->set('from_currency', 'USD')
        ->set('to_currency', 'EGP')
        ->set('rate', '48.75')
        ->set('effective_on', '2026-10-28')
        ->call('save')
        ->assertHasNoErrors();

    $rate = ExchangeRate::query()->where('workspace_id', $workspace->id)->sole();
    expect((string) $rate->rate)->toBe('48.7500000000')
        ->and($rate->created_by)->toBe($accountant->id);
});

it('refuses rates from members without permission and bad input', function () {
    $workspace = Workspace::factory()->business()->create();
    $sales = Membership::factory()->inWorkspace($workspace)->role('sales_staff')->create()->user;
    app(CurrentWorkspace::class)->set($workspace, $sales->activeMembershipIn($workspace)->load('denials'));

    Livewire::actingAs($sales)->test(Rates::class, ['workspace' => $workspace])
        ->set('from_currency', 'USD')
        ->set('to_currency', 'EGP')
        ->set('rate', '48.50')
        ->set('effective_on', '2026-10-28')
        ->call('save')
        ->assertForbidden();

    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace)->load('denials'));
    Livewire::actingAs($workspace->owner)->test(Rates::class, ['workspace' => $workspace])
        ->set('from_currency', 'USD')
        ->set('to_currency', 'USD')
        ->set('rate', '0')
        ->set('effective_on', '2026-10-28')
        ->call('save')
        ->assertHasErrors(['to_currency', 'rate']);
});

it('serves rates through the API', function () {
    $workspace = Workspace::factory()->create();
    ExchangeRate::factory()->for($workspace)->usdToEgp('48.50', '2026-10-28')->create();
    Sanctum::actingAs($workspace->owner);

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/exchange-rates?from=USD&to=EGP&on=2026-10-28")
        ->assertOk()
        ->assertExactJson(['rate' => '48.5000000000', 'effective_on' => '2026-10-28']);

    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/exchange-rates?from=USD&to=EGP&on=2026-10-29")->assertNotFound();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/workspaces/{$workspace->ulid}/exchange-rates?from=USD&to=EGP&on=2026-10-28")->assertNotFound();
});

it('offers today in Cairo as the date of a new rate, even when UTC is still on yesterday', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 00:30', 'Africa/Cairo'));
    $workspace = Workspace::factory()->personal()->create();
    app(CurrentWorkspace::class)->set($workspace, $workspace->owner->activeMembershipIn($workspace));

    Livewire::actingAs($workspace->owner)->test(Rates::class, ['workspace' => $workspace])
        ->assertSet('effective_on', '2026-12-01');
});
