<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 003 tokens on both editions (T041): POST/DELETE api/v1/auth/token and GET api/v1/me.
| Each test signs in as a different bench login, so no login reaches the limiter's 5 a minute.
*/

it('issues a token and shows the profile like the PHP edition', function () {
    $login = BenchData::owner();
    $client = new ParityClient;

    $issued = $client->assertParity('POST', '/api/v1/auth/token', [
        'email' => strtoupper($login['email']),
        'password' => $login['password'],
        'device_name' => 'Contract',
    ], 201);

    $client->withToken($issued->php->json('token'), $issued->rust->json('token'))
        ->assertParity('GET', '/api/v1/me', [], 200);
});

it('refuses a wrong password and validation errors alike', function (string $locale) {
    $login = BenchData::login('business_manager');
    $client = (new ParityClient)->withLocale($locale);

    $client->assertParity('POST', '/api/v1/auth/token', ['email' => $login['email'], 'password' => 'not-the-password', 'device_name' => 'Contract'], 422);
    $client->assertParity('POST', '/api/v1/auth/token', ['email' => 'not-an-email', 'device_name' => str_repeat('x', 101)], 422);
})->with(['ar', 'en']);

it('throttles the sixth attempt in a minute', function () {
    $client = new ParityClient;
    $body = ['email' => 'throttle+'.Str::lower(Str::random(8)).'@financly.test', 'password' => 'wrong-password', 'device_name' => 'Contract'];

    foreach (range(1, 5) as $attempt) {
        $client->assertParity('POST', '/api/v1/auth/token', $body, 422);
    }

    $client->assertParity('POST', '/api/v1/auth/token', $body, 429);
});

it('refuses a revoked token', function () {
    $login = BenchData::login('accountant');
    $client = new ParityClient;

    $issued = $client->send('POST', '/api/v1/auth/token', ['email' => $login['email'], 'password' => $login['password'], 'device_name' => 'Contract']);
    $client->withToken($issued->php->json('token'), $issued->rust->json('token'));

    $client->assertParity('DELETE', '/api/v1/auth/token', [], 204);
    $client->assertParity('GET', '/api/v1/me', [], 401);
});

it('accepts tokens issued by either edition', function () {
    $login = BenchData::login('read_only');
    $client = new ParityClient;

    // The bench tokens were issued by the PHP edition and copied into both databases.
    $client->withToken($login['token'])->assertParity('GET', '/api/v1/me', [], 200);

    // A token issued by the Rust edition, copied into the PHP edition's database.
    $issued = $client->send('POST', '/api/v1/auth/token', ['email' => $login['email'], 'password' => $login['password'], 'device_name' => 'Rust issued']);
    $rustToken = $issued->rust->json('token');
    [$id] = explode('|', $rustToken);
    $row = (array) DB::connection('bench_rust')->table('personal_access_tokens')->find($id);
    $phpTokenId = DB::connection('bench_php')->table('personal_access_tokens')->insertGetId(collect($row)->except('id')->all());

    try {
        $client->withToken($phpTokenId.'|'.Str::after($rustToken, '|'), $rustToken)->assertParity('GET', '/api/v1/me', [], 200);
    } finally {
        DB::connection('bench_php')->table('personal_access_tokens')->delete($phpTokenId);
    }
});
