<?php

use Illuminate\Support\Str;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 007 party statement on both editions (spec 008 T088):
| GET api/v1/workspaces/{workspace}/parties/{party}/statement, per currency, with and without a period.
| Run with `php artisan test --group=contract --filter=PartyStatementContract`.
*/

function partyStatementPath(string $workspace, string $party, array $query = []): string
{
    return "/api/v1/workspaces/{$workspace}/parties/{$party}/statement".($query === [] ? '' : '?'.http_build_query($query));
}

it('serves a party statement like the PHP edition', function (string $period) {
    $login = BenchData::owner();
    $party = BenchData::workspace($login['workspace'])['party'];
    $query = match ($period) {
        'all time' => [],
        'from a date' => ['from' => now()->subMonths(6)->toDateString()],
        'a closed period' => ['from' => now()->subYear()->toDateString(), 'to' => now()->subMonths(2)->toDateString()],
        'a period with no movements' => ['from' => '2001-01-01', 'to' => '2001-12-31'],
    };

    (new ParityClient)->withToken($login['token'])->assertParity('GET', partyStatementPath($login['workspace'], $party, $query), [], 200);
})->with(['all time', 'from a date', 'a closed period', 'a period with no movements']);

it('refuses an invalid statement period in both languages', function (string $locale) {
    $login = BenchData::owner();
    $party = BenchData::workspace($login['workspace'])['party'];
    $client = (new ParityClient)->withToken($login['token'])->withLocale($locale);

    $client->assertParity('GET', partyStatementPath($login['workspace'], $party, ['from' => 'yesterday-ish']), [], 422);
    $client->assertParity('GET', partyStatementPath($login['workspace'], $party, ['from' => now()->toDateString(), 'to' => now()->subDay()->toDateString()]), [], 422);
})->with(['ar', 'en']);

it('splits the statement per currency after a debt in another currency', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);

    $debt = $client->assertParity('POST', "/api/v1/workspaces/{$login['workspace']}/debts", [
        'direction' => 'i_owe',
        'party' => $bench['party'],
        'title' => 'Contract USD statement',
        'amount' => '320.75',
        'currency' => 'USD',
        'started_on' => now()->startOfMonth()->toDateString(),
        'origin' => 'existing_balance',
        'installments_count' => 2,
        'frequency' => 'monthly',
        'client_request_id' => (string) Str::uuid(),
    ], 201)->php->json('id');

    $client->assertParity('POST', "/api/v1/workspaces/{$login['workspace']}/debts/{$debt}/payments", [
        'amount' => '100',
        'paid_on' => now()->startOfMonth()->toDateString(),
        'money_account' => $bench['usd_account'],
        'client_request_id' => (string) Str::uuid(),
    ], 201);

    $client->assertParity('GET', partyStatementPath($login['workspace'], $bench['party']), [], 200);
    $client->assertParity('GET', partyStatementPath($login['workspace'], $bench['party'], ['from' => now()->startOfMonth()->toDateString()]), [], 200);
});

it('applies the statement permissions and hides other workspaces', function () {
    $login = BenchData::owner();
    $party = BenchData::workspace($login['workspace'])['party'];
    $outsider = BenchData::outsiderOf($login['workspace']);

    (new ParityClient)->withToken(BenchData::login('read_only')['token'])->assertParity('GET', partyStatementPath($login['workspace'], $party), [], 200);
    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', partyStatementPath($login['workspace'], $party), [], 404);
    (new ParityClient)->withToken($login['token'])->assertParity('GET', partyStatementPath($login['workspace'], '01NONEXISTENT0000000000000'), [], 404);
});
