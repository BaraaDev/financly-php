<?php

use App\Enums\RateSource;
use App\Enums\TransactionKind;
use App\Livewire\Currencies\Rates;
use App\Livewire\Transactions\Form;
use App\Models\ExchangeRate;
use App\Models\ExchangeRateFetch;
use App\Models\JournalLine;
use App\Models\MoneyAccount;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/**
 * Replace any earlier fake, so each call decides what the source returns next.
 */
function fakeSourceWith(mixed $response): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['open.er-api.com/*' => $response]);
}

function fakeSource(array $rates = ['USD' => 1, 'EGP' => 47.67, 'SAR' => 3.75, 'EUR' => 0.92], int $status = 200, array $overrides = []): void
{
    fakeSourceWith(Http::response([
        'result' => 'success',
        'base_code' => 'USD',
        'time_last_update_unix' => CarbonImmutable::parse('2026-10-30 00:00', 'UTC')->getTimestamp(),
        'rates' => $rates,
        ...$overrides,
    ], $status));
}

function todaysRate(Workspace $workspace, string $from): ?ExchangeRate
{
    return ExchangeRate::query()->withoutGlobalScopes()
        ->where('workspace_id', $workspace->id)->where('from_currency', $from)->where('to_currency', $workspace->base_currency)
        ->whereDate('effective_on', '2026-10-30')->first();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($this->workspace)->bank()->inCurrency('USD')->create();
    MoneyAccount::factory()->for($this->workspace)->cash()->inCurrency('SAR')->create();
    MoneyAccount::factory()->for($this->workspace)->bank()->create();
});

it('saves today\'s rate for each foreign currency the workspace uses, as automatic', function () {
    fakeSource();

    $this->artisan('financly:sync-exchange-rates')->assertSuccessful();

    expect(todaysRate($this->workspace, 'USD'))->rate->toBe('47.6700000000')->source->toBe(RateSource::Automatic)->created_by->toBeNull()
        ->and(todaysRate($this->workspace, 'SAR')->rate)->toBe('12.7120000000')
        ->and(todaysRate($this->workspace, 'EUR'))->toBeNull()
        ->and(ExchangeRateFetch::latestSuccessful())->rates_saved->toBe(2);
});

it('updates today\'s automatic rate in place and never duplicates it', function () {
    fakeSource();
    $this->artisan('financly:sync-exchange-rates');
    fakeSource(['USD' => 1, 'EGP' => 48.10, 'SAR' => 3.75]);

    $this->artisan('financly:sync-exchange-rates');
    $this->artisan('financly:sync-exchange-rates');

    expect(todaysRate($this->workspace, 'USD')->rate)->toBe('48.1000000000')
        ->and(ExchangeRate::query()->withoutGlobalScopes()->where('workspace_id', $this->workspace->id)->count())->toBe(2);
});

it('skips base-only and archived workspaces, archived accounts and currencies the source lacks', function () {
    $egpOnly = Workspace::factory()->personal()->create();
    MoneyAccount::factory()->for($egpOnly)->bank()->create();
    $archived = Workspace::factory()->personal()->archived()->create();
    MoneyAccount::factory()->for($archived)->bank()->inCurrency('USD')->create();
    MoneyAccount::factory()->for($this->workspace)->bank()->inCurrency('EUR')->archived()->create();
    fakeSource(['USD' => 1, 'EGP' => 47.67, 'EUR' => 0.92]);

    $this->artisan('financly:sync-exchange-rates')->assertSuccessful();

    expect(ExchangeRate::query()->withoutGlobalScopes()->whereIn('workspace_id', [$egpOnly->id, $archived->id])->count())->toBe(0)
        ->and(todaysRate($this->workspace, 'EUR'))->toBeNull()
        ->and(todaysRate($this->workspace, 'SAR'))->toBeNull()
        ->and(todaysRate($this->workspace, 'USD'))->not->toBeNull();
});

it('never changes recorded transactions', function () {
    ExchangeRate::factory()->for($this->workspace)->usdToEgp('48.50', '2026-10-30')->create();
    $usd = MoneyAccount::query()->where('currency', 'USD')->first();
    $income = record($usd, TransactionKind::Income, '100', category($this->workspace, 'freelance'), '2026-10-30');
    ExchangeRate::query()->withoutGlobalScopes()->delete();
    fakeSource();

    $this->artisan('financly:sync-exchange-rates');

    expect($income->refresh()->base_amount_minor)->toBe(485_000)
        ->and(JournalLine::query()->pluck('base_amount_minor')->unique()->all())->toBe([485_000]);
});

it('writes nothing when the source fails, and records why', function (Closure $fake, string $reason) {
    $fake();
    $before = ExchangeRate::query()->withoutGlobalScopes()->count();

    $this->artisan('financly:sync-exchange-rates')->assertFailed();

    expect(ExchangeRate::query()->withoutGlobalScopes()->count())->toBe($before)
        ->and(ExchangeRateFetch::query()->latest('id')->first())
        ->status->toBe(ExchangeRateFetch::FAILED)
        ->error->toContain($reason);
})->with([
    'server error' => [fn () => fakeSource(status: 500), '500'],
    'error result' => [fn () => fakeSource(overrides: ['result' => 'error']), 'result'],
    'wrong base' => [fn () => fakeSource(overrides: ['base_code' => 'EUR']), 'base'],
    'malformed' => [fn () => fakeSourceWith(Http::response('not json', 200)), 'rates'],
    'bad rate' => [fn () => fakeSource(['USD' => 1, 'EGP' => -1]), 'rates'],
]);

it('never touches a manual rate, and editing an automatic rate makes it manual', function () {
    ExchangeRate::factory()->for($this->workspace)->usdToEgp('48.00', '2026-10-30')->create(['created_by' => $this->workspace->owner_id]);
    fakeSource();
    $this->artisan('financly:sync-exchange-rates');

    expect(todaysRate($this->workspace, 'USD'))->rate->toBe('48.0000000000')->source->toBe(RateSource::Manual)
        ->and(todaysRate($this->workspace, 'SAR')->source)->toBe(RateSource::Automatic);

    enterAs($this->workspace, $this->workspace->owner);
    Livewire::actingAs($this->workspace->owner)->test(Rates::class, ['workspace' => $this->workspace])
        ->set('from_currency', 'SAR')
        ->set('rate', '12.80')
        ->set('effective_on', '2026-10-30')
        ->call('save')
        ->assertHasNoErrors();

    fakeSource(['USD' => 1, 'EGP' => 50, 'SAR' => 3.75]);
    $this->artisan('financly:sync-exchange-rates');

    expect(todaysRate($this->workspace, 'SAR'))->rate->toBe('12.8000000000')->source->toBe(RateSource::Manual);
});

it('saves the transaction form\'s inline rate as manual', function () {
    $usd = MoneyAccount::query()->where('currency', 'USD')->first();
    enterAs($this->workspace, $this->workspace->owner);

    Livewire::actingAs($this->workspace->owner)->test(Form::class, ['workspace' => $this->workspace])
        ->call('open', 'income', null, $usd->ulid)
        ->set('form.amount', '100')
        ->call('pickCategory', category($this->workspace, 'freelance')->ulid)
        ->call('save')
        ->set('rateValue', '48.50')
        ->call('saveRate')
        ->assertHasNoErrors();

    expect(todaysRate($this->workspace, 'USD')->source)->toBe(RateSource::Manual);
});

it('shows each rate\'s origin, the last successful update and the source', function () {
    ExchangeRate::factory()->for($this->workspace)->usdToEgp('48.00', '2026-10-29')->create(['created_by' => $this->workspace->owner_id]);
    fakeSource();
    $this->artisan('financly:sync-exchange-rates');
    fakeSourceWith(Http::response('', 500));
    $this->artisan('financly:sync-exchange-rates');
    enterAs($this->workspace, $this->workspace->owner);

    Livewire::actingAs($this->workspace->owner)->test(Rates::class, ['workspace' => $this->workspace])
        ->assertSee('تلقائي')
        ->assertSee($this->workspace->owner->name)
        ->assertSee('آخر تحديث تلقائي')
        ->assertSee('Rates by Exchange Rate API')
        ->assertSee('https://www.exchangerate-api.com');
});

it('is scheduled every three hours', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command, 'financly:sync-exchange-rates'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 */3 * * *');
});
