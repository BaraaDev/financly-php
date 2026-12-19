<?php

use Illuminate\Support\Facades\DB;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 003 parties on both editions (T043): GET api/v1/workspaces/{workspace}/parties.
*/

it('lists and filters parties like the PHP edition', function (array $query) {
    $login = BenchData::owner();
    $path = "/api/v1/workspaces/{$login['workspace']}/parties".($query === [] ? '' : '?'.http_build_query($query));

    (new ParityClient)->withToken($login['token'])->assertParity('GET', $path, [], 200);
})->with([
    'all' => [[]],
    'search' => [['q' => 'a']],
    'role' => [['role' => 'customer']],
    'archived' => [['archived' => '1']],
    'combined' => [['q' => 'e', 'role' => 'supplier', 'archived' => '0']],
]);

it('follows the cursor pages', function () {
    $login = BenchData::owner();
    $client = (new ParityClient)->withToken($login['token']);
    $path = "/api/v1/workspaces/{$login['workspace']}/parties";

    for ($page = 0; $page < 3 && $path !== null; $page++) {
        $exchange = $client->assertParity('GET', $path, [], 200);
        $next = $exchange->php->json('links.next');
        $path = $next === null ? null : str_replace($client->phpBaseUrl, '', $next);
    }
});

it('refuses bad filters in both languages', function (string $locale) {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}/parties?role=bogus&archived=maybe&q=".str_repeat('x', 161), [], 422);
})->with(['ar', 'en']);

it('hides another workspace\'s parties', function () {
    $login = BenchData::owner();
    $outsider = BenchData::outsiderOf($login['workspace']);

    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}/parties", [], 404);
});

it('answers a token user in their own language over Accept-Language', function () {
    $login = BenchData::owner();
    $previous = DB::connection('bench_php')->table('users')->where('email', $login['email'])->value('locale');

    foreach (['bench_php', 'bench_rust'] as $connection) {
        DB::connection($connection)->table('users')->where('email', $login['email'])->update(['locale' => 'ar']);
    }

    try {
        $exchange = (new ParityClient)->withToken($login['token'])->withLocale('en')
            ->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}/parties?role=bogus", [], 422);

        expect($exchange->php->json('message'))->not->toContain('The selected');
    } finally {
        foreach (['bench_php', 'bench_rust'] as $connection) {
            DB::connection($connection)->table('users')->where('email', $login['email'])->update(['locale' => $previous]);
        }
    }
});
