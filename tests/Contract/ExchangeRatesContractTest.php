<?php

use Illuminate\Support\Facades\DB;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Edition parity for GET api/v1/workspaces/{workspace}/exchange-rates (spec 008 T078, spec 005).
| Both editions must serve copies of the same bench data (PHP on financly_bench_php at 8200, Rust on
| financly_bench_rust at 8100). Bench members use their seeded tokens, which both copies hold.
| PHP answers in the token user's language, whatever Accept-Language says, so each locale case signs
| in as a member whose language it is and sends the same Accept-Language.
| Every bench role holds currencies.view, so "a role without the permission" has no bench case.
| Run with `php artisan test --group=contract --filter=ExchangeRatesContract`.
*/

/**
 * The bench workspace with exchange rates, its newest rate, a member for each language, and a
 * workspace none of them belongs to.
 *
 * @return array{workspace: object, rate: object, members: array<string, string>, other: ?string}
 */
function exchangeRatesBench(): array
{
    static $bench = null;

    if ($bench !== null) {
        return $bench;
    }

    $db = DB::connection('bench_php');

    $workspace = $db->table('workspaces')
        ->whereNull('archived_at')
        ->whereExists(fn ($query) => $query->from('exchange_rates')->whereColumn('exchange_rates.workspace_id', 'workspaces.id'))
        ->orderBy('id')
        ->first(['id', 'ulid', 'base_currency']);

    expect($workspace)->not->toBeNull('The bench data has no workspace with exchange rates: rebuild the bench templates.');

    $members = $db->table('memberships')
        ->join('users', 'users.id', '=', 'memberships.user_id')
        ->where('memberships.workspace_id', $workspace->id)
        ->where('memberships.status', 'active')
        ->where('users.email', 'like', 'bench+%')
        ->orderBy('users.id')
        ->get(['users.id', 'users.email', 'users.locale']);

    return $bench = [
        'workspace' => $workspace,
        'rate' => $db->table('exchange_rates')->where('workspace_id', $workspace->id)->orderByDesc('effective_on')->first(['from_currency', 'to_currency', 'effective_on']),
        'members' => $members->groupBy('locale')->map(fn ($users) => $users->first()->email)->all(),
        'other' => $db->table('workspaces')
            ->whereNotExists(fn ($query) => $query->from('memberships')->whereColumn('memberships.workspace_id', 'workspaces.id')->whereIn('memberships.user_id', $members->pluck('id')))
            ->orderBy('id')
            ->value('ulid'),
    ];
}

/**
 * A client using the seeded token of the bench member who speaks `$locale`. Signing in here would
 * run into the login limiter, which the other contract files already use up for the owner.
 */
function exchangeRatesClient(string $locale): ParityClient
{
    $email = exchangeRatesBench()['members'][$locale] ?? null;

    expect($email)->not->toBeNull("The bench workspace has no member whose language is {$locale}.");

    $token = collect(BenchData::users())->firstWhere('email', $email)['token'] ?? null;

    expect($token)->not->toBeNull("{$email} has no seeded token.");

    return (new ParityClient)->withLocale($locale)->withToken($token);
}

function exchangeRatesPath(): string
{
    return '/api/v1/workspaces/'.exchangeRatesBench()['workspace']->ulid.'/exchange-rates';
}

it('serves the rate of a day, the inverse pair and the same currency', function (string $locale) {
    ['rate' => $rate, 'workspace' => $workspace] = exchangeRatesBench();
    $day = substr((string) $rate->effective_on, 0, 10);
    $client = exchangeRatesClient($locale);

    $direct = $client->assertParity('GET', exchangeRatesPath(), ['from' => $rate->from_currency, 'to' => $rate->to_currency, 'on' => $day], 200);
    expect($direct->json('effective_on'))->toBe($day)
        ->and($direct->json('rate'))->toMatch('/^\d+\.\d{10}$/');

    $client->assertParity('GET', exchangeRatesPath(), ['from' => $rate->to_currency, 'to' => $rate->from_currency, 'on' => $day], 200);
    $client->assertParity('GET', exchangeRatesPath(), ['from' => $workspace->base_currency, 'to' => $workspace->base_currency, 'on' => $day], 200);
})->with(['ar', 'en']);

it('answers 404 for a day or pair without a rate', function () {
    ['rate' => $rate, 'workspace' => $workspace] = exchangeRatesBench();
    $day = substr((string) $rate->effective_on, 0, 10);
    $missingDay = DB::connection('bench_php')->selectOne(
        'SELECT (?::date + 1)::text AS day WHERE NOT EXISTS (SELECT 1 FROM exchange_rates WHERE workspace_id = ? AND effective_on = ?::date + 1)',
        [$day, $workspace->id, $day],
    )?->day;

    expect($missingDay)->not->toBeNull();

    $client = exchangeRatesClient('ar');
    $client->assertParity('GET', exchangeRatesPath(), ['from' => $rate->from_currency, 'to' => $rate->to_currency, 'on' => $missingDay], 404);
    $client->assertParity('GET', exchangeRatesPath(), ['from' => 'JPY', 'to' => 'KWD', 'on' => $day], 404);
});

it('validates the query in the member\'s language', function (string $locale, array $query) {
    exchangeRatesClient($locale)->assertParity('GET', exchangeRatesPath(), $query, 422);
})->with(['ar', 'en'])->with([
    'nothing' => [[]],
    'wrong values' => [['from' => 'US', 'to' => 'XXX', 'on' => '28-10-2026']],
    'impossible day' => [['from' => 'USD', 'to' => 'EGP', 'on' => '2026-02-30']],
    'lowercase code' => [['from' => 'usd', 'to' => 'EGP', 'on' => '2026-10-01']],
]);

it('hides other workspaces and refuses guests', function () {
    $query = ['from' => 'USD', 'to' => 'EGP', 'on' => '2026-10-01'];
    $client = exchangeRatesClient('ar');
    $other = exchangeRatesBench()['other'];

    // Bench data with a single workspace only has the unknown ULID to check.
    if ($other !== null) {
        $client->assertParity('GET', "/api/v1/workspaces/{$other}/exchange-rates", $query, 404);
    }

    $client->assertParity('GET', '/api/v1/workspaces/01JUNKNOWNWORKSPACE0000000/exchange-rates', $query, 404);
    (new ParityClient)->assertParity('GET', exchangeRatesPath(), $query, 401);
});
