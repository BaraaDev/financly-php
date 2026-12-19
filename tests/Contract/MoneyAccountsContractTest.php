<?php

use Illuminate\Support\Str;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 004 money accounts on both editions (spec 008 T062): GET, POST and PATCH
| api/v1/workspaces/{workspace}/money-accounts, plus archive and restore.
| Run with `php artisan test --group=contract --filter=MoneyAccountsContract`.
*/

function moneyAccountsPath(string $workspace, string $suffix = ''): string
{
    return "/api/v1/workspaces/{$workspace}/money-accounts{$suffix}";
}

it('lists the accounts like the PHP edition', function (array $query) {
    $login = BenchData::owner();
    $path = moneyAccountsPath($login['workspace']).($query === [] ? '' : '?'.http_build_query($query));

    (new ParityClient)->withToken($login['token'])->assertParity('GET', $path, [], 200);
})->with([
    'active' => [[]],
    'archived' => [['archived' => '1']],
]);

it('creates, renames, archives and restores an account', function () {
    $login = BenchData::owner();
    $client = (new ParityClient)->withToken($login['token']);
    $name = 'Contract '.Str::random(8);

    $created = $client->assertParity('POST', moneyAccountsPath($login['workspace']), [
        'kind' => 'bank',
        'name' => $name,
        'currency' => 'EGP',
        'opening_balance' => '1250.75',
        'institution' => 'NBE',
        'low_balance' => '100',
    ], 201);
    $account = $created->php->json('id');

    $client->assertParity('PATCH', moneyAccountsPath($login['workspace'], "/{$account}"), [
        'name' => "{$name} renamed",
        'institution' => 'CIB',
        'low_balance' => null,
    ], 200);

    $client->assertParity('POST', moneyAccountsPath($login['workspace'], "/{$account}/archive"), [], 422);
    $client->assertParity('POST', moneyAccountsPath($login['workspace'], "/{$account}/archive"), ['confirm_non_zero' => true], 200);
    $client->assertParity('GET', moneyAccountsPath($login['workspace']).'?archived=1', [], 200);
    $client->assertParity('POST', moneyAccountsPath($login['workspace'], "/{$account}/restore"), [], 200);
});

it('creates a card with its limit and payment day', function () {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->assertParity('POST', moneyAccountsPath($login['workspace']), [
        'kind' => 'card',
        'name' => 'Contract card '.Str::random(8),
        'currency' => 'EGP',
        'opening_balance' => '300',
        'credit_limit' => '20000',
        'payment_day' => 25,
    ], 201);
});

it('refuses invalid accounts in both languages', function (string $locale, array $body) {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('POST', moneyAccountsPath($login['workspace']), $body, 422);
})->with(['ar', 'en'])->with([
    'empty' => [[]],
    'bad values' => [['kind' => 'vault', 'name' => str_repeat('x', 121), 'currency' => 'XXX', 'opening_balance' => 'abc']],
    'card without limit' => [['kind' => 'card', 'name' => 'Card', 'currency' => 'EGP', 'opening_balance' => '0', 'payment_day' => 40]],
]);

it('applies the account permissions', function (string $role, string $method, string $suffix, array $body) {
    $owner = BenchData::owner();
    $login = BenchData::login($role);
    $account = BenchData::workspace($owner['workspace'])['bank_account'];
    $suffix = str_replace('{account}', $account, $suffix);

    (new ParityClient)->withToken($login['token'])->assertParity($method, moneyAccountsPath($login['workspace'], $suffix), $body);
})->with([
    'read only lists' => ['read_only', 'GET', '', []],
    'read only cannot add' => ['read_only', 'POST', '', ['kind' => 'cash', 'name' => 'Nope', 'currency' => 'EGP', 'opening_balance' => '0']],
    'read only cannot edit' => ['read_only', 'PATCH', '/{account}', ['name' => 'Nope']],
    'accountant cannot archive' => ['accountant', 'POST', '/{account}/archive', []],
]);

it('hides another workspace\'s accounts', function () {
    $login = BenchData::owner();
    $outsider = BenchData::outsiderOf($login['workspace']);
    $account = BenchData::workspace($login['workspace'])['bank_account'];
    $client = (new ParityClient)->withToken($outsider['token']);

    $client->assertParity('GET', moneyAccountsPath($login['workspace']), [], 404);
    $client->assertParity('PATCH', moneyAccountsPath($outsider['workspace'], "/{$account}"), ['name' => 'Nope'], 404);
});
