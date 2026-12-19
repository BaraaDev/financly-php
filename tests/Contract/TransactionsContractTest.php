<?php

use Illuminate\Support\Str;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 004 transactions on both editions (spec 008 T064): list, record (with repeat and idempotent
| replay), show, correct and delete under api/v1/workspaces/{workspace}/transactions.
| Run with `php artisan test --group=contract --filter=TransactionsContract`.
*/

function transactionsPath(string $workspace, string $suffix = ''): string
{
    return "/api/v1/workspaces/{$workspace}/transactions{$suffix}";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function contractExpense(array $bench, array $overrides = []): array
{
    return [
        'kind' => 'expense',
        'occurred_on' => now()->toDateString(),
        'amount' => '125.50',
        'money_account' => $bench['bank_account'],
        'category' => $bench['expense_category'],
        'description' => 'Contract expense',
        'client_request_id' => (string) Str::uuid(),
        ...$overrides,
    ];
}

it('lists and filters transactions like the PHP edition', function (string $filter) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $query = match ($filter) {
        'all' => [],
        'kind' => ['kind' => 'expense'],
        'account' => ['account' => $bench['bank_account']],
        'category' => ['category' => $bench['expense_category']],
        'party' => ['party' => $bench['party']],
        'month' => ['month' => now()->format('Y-m')],
        'range' => ['from' => now()->subMonths(2)->toDateString(), 'to' => now()->toDateString()],
        'search' => ['q' => 'a'],
        'recurring' => ['recurring' => '1'],
        'without attachments' => ['attachments' => '0'],
    };
    $path = transactionsPath($login['workspace']).($query === [] ? '' : '?'.http_build_query($query));

    (new ParityClient)->withToken($login['token'])->assertParity('GET', $path, [], 200);
})->with(['all', 'kind', 'account', 'category', 'party', 'month', 'range', 'search', 'recurring', 'without attachments']);

it('follows the cursor pages', function () {
    $login = BenchData::owner();
    $client = (new ParityClient)->withToken($login['token']);
    $path = transactionsPath($login['workspace']);

    for ($page = 0; $page < 3 && $path !== null; $page++) {
        $exchange = $client->assertParity('GET', $path, [], 200);
        $next = $exchange->php->json('links.next');
        $path = $next === null ? null : str_replace($client->phpBaseUrl, '', $next);
    }
});

it('refuses bad filters in both languages', function (string $locale) {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('GET', transactionsPath($login['workspace']).'?kind=gift&month=2026-13&from=2026-05-01&to=2026-04-01&q='.str_repeat('x', 161), [], 422);
})->with(['ar', 'en']);

it('shows a bench transaction with its history', function () {
    $login = BenchData::owner();
    $transaction = BenchData::workspace($login['workspace'])['transaction'];

    (new ParityClient)->withToken($login['token'])->assertParity('GET', transactionsPath($login['workspace'], "/{$transaction}"), [], 200);
});

it('records, replays, corrects and deletes an expense', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);
    $body = contractExpense($bench, ['party' => $bench['party'], 'note' => 'Contract note']);

    $created = $client->assertParity('POST', transactionsPath($login['workspace']), $body, 201);
    $client->assertParity('POST', transactionsPath($login['workspace']), $body, 200);

    $transaction = $created->php->json('id');
    $path = transactionsPath($login['workspace'], "/{$transaction}");
    $version = $created->php->json('version');

    $client->assertParity('PATCH', $path, [...contractExpense($bench, ['amount' => '140']), 'version' => $version], 200);
    $client->assertParity('PATCH', $path, [...contractExpense($bench), 'version' => $version], 409);
    $client->assertParity('GET', $path, [], 200);
    $client->assertParity('DELETE', $path, ['version' => $version], 409);
    $client->assertParity('DELETE', $path, ['version' => $version + 1], 204);
    $client->assertParity('GET', $path, [], 404);

    $listed = $client->assertParity('GET', transactionsPath($login['workspace']).'?q=Contract', [], 200);
    expect(collect($listed->php->json('data'))->pluck('id'))->not->toContain($transaction);
});

it('records income and transfers', function (string $kind) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);

    $body = match ($kind) {
        'income' => contractExpense($bench, ['kind' => 'income', 'category' => $bench['income_category'], 'amount' => '5000', 'description' => null]),
        'transfer' => contractExpense($bench, ['kind' => 'transfer', 'category' => null, 'to_money_account' => $bench['savings_account'], 'amount' => '750', 'description' => null]),
        'cross-currency transfer' => contractExpense($bench, ['kind' => 'transfer', 'category' => null, 'to_money_account' => $bench['usd_account'], 'amount' => '1000', 'to_amount' => '20', 'description' => null]),
    };

    (new ParityClient)->withToken($login['token'])->assertParity('POST', transactionsPath($login['workspace']), $body, 201);
})->with(['income', 'transfer', 'cross-currency transfer']);

it('records a repeating expense', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);

    (new ParityClient)->withToken($login['token'])->assertParity('POST', transactionsPath($login['workspace']), contractExpense($bench, [
        'repeat' => ['frequency' => 'monthly', 'interval' => 1, 'end_mode' => 'after_count', 'max_occurrences' => 3, 'mode' => 'confirm'],
    ]), 201);
});

it('refuses invalid transactions in both languages', function (string $locale, string $case) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);

    $body = match ($case) {
        'empty' => [],
        'bad values' => contractExpense($bench, ['kind' => 'gift', 'amount' => '-3', 'occurred_on' => 'soon', 'client_request_id' => 'nope', 'description' => str_repeat('x', 161)]),
        'wrong category kind' => contractExpense($bench, ['category' => $bench['income_category']]),
        'currency mismatch' => contractExpense($bench, ['currency' => 'USD']),
        'transfer to itself' => contractExpense($bench, ['kind' => 'transfer', 'category' => null, 'to_money_account' => $bench['bank_account']]),
        'transfer with repeat' => contractExpense($bench, ['kind' => 'transfer', 'category' => null, 'to_money_account' => $bench['savings_account'], 'repeat' => ['frequency' => 'monthly']]),
        'repeat without end' => contractExpense($bench, ['repeat' => ['frequency' => 'monthly', 'end_mode' => 'on_date', 'mode' => 'automatic']]),
    };

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('POST', transactionsPath($login['workspace']), $body, 422);
})->with(['ar', 'en'])->with(['empty', 'bad values', 'wrong category kind', 'currency mismatch', 'transfer to itself', 'transfer with repeat', 'repeat without end']);

it('applies the transaction permissions and hides other workspaces', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $readOnly = BenchData::login('read_only');
    $outsider = BenchData::outsiderOf($login['workspace']);
    $path = transactionsPath($login['workspace'], "/{$bench['transaction']}");

    (new ParityClient)->withToken($readOnly['token'])->assertParity('GET', transactionsPath($login['workspace']), [], 200);
    (new ParityClient)->withToken($readOnly['token'])->assertParity('POST', transactionsPath($login['workspace']), contractExpense($bench), 403);
    (new ParityClient)->withToken($readOnly['token'])->assertParity('DELETE', $path, ['version' => 1], 403);
    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', $path, [], 404);
    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', transactionsPath($outsider['workspace'], "/{$bench['transaction']}"), [], 404);
});
