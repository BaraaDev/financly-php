<?php

/*
|--------------------------------------------------------------------------
| Benchmark scenarios (spec 008, data-model.md "Benchmark scenario")
|--------------------------------------------------------------------------
|
| Data only: read by `financly:benchmark` (correctness pass) and, exported as JSON, by the k6 scripts
| in tests/Benchmark/k6. Each scenario has:
|
| - kind: api, web or mixed;
| - auth: token (bearer from tokens.json), session (login with the CSRF token) or none;
| - writes: true resets the bench databases before the scenario;
| - load: false keeps the scenario out of the load pass (it still runs in the correctness pass);
| - gaps: parity gaps (parity-gaps.md) that can make the Rust edition miss this scenario;
| - requests: run in order on every iteration. Only the requests with measure !== false count, except
|   in mixed scenarios, where every request counts;
| - mix (mixed only): scenario keys with weights that add up to 100.
|
| Request fields: method, path, query, body, multipart, bearer, save (variable => JSON path) and check
| (status plus a JSON path that must exist, or an HTML marker that must appear). Single resources are
| not wrapped in "data" (JsonResource::withoutWrapping); paginated lists are. A wrong response is an error. Placeholders such as {workspace} come from tokens.json (the user's workspace fixtures),
| from earlier saves, or are generated: {uuid} (fresh per request), {unique}, {today}, {rate_day},
| {email}, {password}.
|
*/

$apiGaps = ['PG-TOKENS', 'PG-ROLES'];
$listGaps = ['PG-TOKENS', 'PG-ROLES', 'PG-SOFTDELETE'];
$webGaps = ['PG-I18N', 'PG-ROLES'];
$workspace = '/api/v1/workspaces/{workspace}';

$createTransaction = [
    'method' => 'POST',
    'path' => "{$workspace}/transactions",
    'body' => [
        'kind' => 'expense',
        'occurred_on' => '{today}',
        'money_account' => '{bank_account}',
        'amount' => '12.50',
        'category' => '{expense_category}',
        'description' => 'k6 expense',
        'client_request_id' => '{uuid}',
    ],
    'save' => ['created_transaction' => 'id', 'created_version' => 'version'],
    'check' => ['status' => 201, 'json' => 'id'],
];

$uploadReceipt = [
    'method' => 'POST',
    'path' => "{$workspace}/transactions/{created_transaction}/attachments",
    'multipart' => ['file' => 'receipt.png'],
    'save' => ['attachment' => 'id'],
    'check' => ['status' => 201, 'json' => 'id'],
];

$createEmptyAccount = [
    'method' => 'POST',
    'path' => "{$workspace}/money-accounts",
    'body' => ['kind' => 'cash', 'name' => 'k6 account {unique}', 'currency' => 'EGP', 'opening_balance' => '0'],
    'save' => ['created_account' => 'id'],
    'check' => ['status' => 201, 'json' => 'id'],
];

$payDebt = [
    'method' => 'POST',
    'path' => "{$workspace}/debts/{debt}/payments",
    'body' => ['amount' => '1.00', 'paid_on' => '{today}', 'money_account' => '{bank_account}', 'client_request_id' => '{uuid}'],
    'save' => ['payment' => 'id'],
    'check' => ['status' => 201, 'json' => 'id'],
];

$unmeasured = fn (array $request): array => [...$request, 'measure' => false];

$api = fn (array $requests, bool $writes = false, array $gaps = [], bool $load = true, ?string $note = null): array => array_filter([
    'kind' => 'api',
    'auth' => 'token',
    'writes' => $writes,
    'load' => $load,
    'note' => $note,
    'gaps' => $gaps === [] ? ['PG-TOKENS', 'PG-ROLES'] : $gaps,
    'requests' => $requests,
], fn (mixed $value): bool => $value !== null);

$get = fn (string $path, string $json = 'data', array $query = []): array => array_filter([
    'method' => 'GET',
    'path' => $path,
    'query' => $query === [] ? null : $query,
    'check' => ['status' => 200, 'json' => $json],
]);

$web = fn (string $path, string $marker = 'Bench '): array => [
    'kind' => 'web',
    'auth' => 'session',
    'writes' => false,
    'load' => true,
    'gaps' => $webGaps,
    'requests' => [['method' => 'GET', 'path' => $path, 'check' => ['status' => 200, 'html' => $marker]]],
];

$throttled = 'Rate-limited by throttle:login (5 per minute per e-mail), so it is checked for correctness only.';

return [
    // The 29 /api/v1 routes, keyed by route name without "api.v1.".
    'api.auth.token.store' => [
        ...$api([[
            'method' => 'POST',
            'path' => '/api/v1/auth/token',
            'body' => ['email' => '{email}', 'password' => '{password}', 'device_name' => 'k6'],
            'check' => ['status' => 201, 'json' => 'token'],
        ]], writes: true, load: false, note: $throttled),
        'auth' => 'none',
    ],
    'api.auth.token.destroy' => $api([
        $unmeasured([
            'method' => 'POST',
            'path' => '/api/v1/auth/token',
            'body' => ['email' => '{email}', 'password' => '{password}', 'device_name' => 'k6'],
            'save' => ['issued_token' => 'token'],
            'check' => ['status' => 201, 'json' => 'token'],
        ]),
        ['method' => 'DELETE', 'path' => '/api/v1/auth/token', 'bearer' => '{issued_token}', 'check' => ['status' => 204]],
    ], writes: true, load: false, note: $throttled),
    'api.me' => $api([$get('/api/v1/me', 'id')], gaps: ['PG-TOKENS']),
    'api.workspaces.show' => $api([$get($workspace, 'id')]),
    'api.exchange-rates.show' => $api([$get("{$workspace}/exchange-rates", 'rate', ['from' => 'USD', 'to' => 'EGP', 'on' => '{rate_day}'])]),
    'api.parties.index' => $api([$get("{$workspace}/parties")]),
    'api.money-accounts.index' => $api([$get("{$workspace}/money-accounts")]),
    'api.money-accounts.store' => $api([$createEmptyAccount], writes: true),
    'api.money-accounts.update' => $api([[
        'method' => 'PATCH',
        'path' => "{$workspace}/money-accounts/{cash_account}",
        'body' => ['name' => 'Bench cash', 'low_balance' => '100'],
        'check' => ['status' => 200, 'json' => 'id'],
    ]], writes: true),
    'api.money-accounts.archive' => $api([
        $unmeasured($createEmptyAccount),
        ['method' => 'POST', 'path' => "{$workspace}/money-accounts/{created_account}/archive", 'check' => ['status' => 200, 'json' => 'id']],
    ], writes: true),
    'api.money-accounts.restore' => $api([
        $unmeasured($createEmptyAccount),
        $unmeasured(['method' => 'POST', 'path' => "{$workspace}/money-accounts/{created_account}/archive", 'check' => ['status' => 200, 'json' => 'id']]),
        ['method' => 'POST', 'path' => "{$workspace}/money-accounts/{created_account}/restore", 'check' => ['status' => 200, 'json' => 'id']],
    ], writes: true),
    'api.categories.index' => $api([$get("{$workspace}/categories", '0.id')]),
    'api.categories.store' => $api([[
        'method' => 'POST',
        'path' => "{$workspace}/categories",
        'body' => ['kind' => 'expense', 'name_ar' => 'k6 {unique}', 'name_en' => 'k6 {unique}'],
        'check' => ['status' => 201, 'json' => 'id'],
    ]], writes: true),
    'api.transactions.index' => $api([$get("{$workspace}/transactions")], gaps: $listGaps),
    'api.transactions.store' => $api([$createTransaction], writes: true),
    'api.transactions.show' => $api([$get("{$workspace}/transactions/{transaction}", 'id')], gaps: $listGaps),
    'api.transactions.update' => $api([
        $unmeasured($createTransaction),
        [
            'method' => 'PATCH',
            'path' => "{$workspace}/transactions/{created_transaction}",
            'body' => [...$createTransaction['body'], 'amount' => '13.75', 'version' => '{created_version}'],
            'check' => ['status' => 200, 'json' => 'id'],
        ],
    ], writes: true, gaps: $listGaps),
    'api.transactions.destroy' => $api([
        $unmeasured($createTransaction),
        ['method' => 'DELETE', 'path' => "{$workspace}/transactions/{created_transaction}", 'body' => ['version' => '{created_version}'], 'check' => ['status' => 204]],
    ], writes: true, gaps: $listGaps),
    'api.transactions.attachments.store' => $api([$unmeasured($createTransaction), $uploadReceipt], writes: true),
    'api.attachments.show' => $api([
        $unmeasured($createTransaction),
        $unmeasured($uploadReceipt),
        ['method' => 'GET', 'path' => "{$workspace}/attachments/{attachment}", 'check' => ['status' => 200]],
    ], writes: true),
    'api.attachments.destroy' => $api([
        $unmeasured($createTransaction),
        $unmeasured($uploadReceipt),
        ['method' => 'DELETE', 'path' => "{$workspace}/attachments/{attachment}", 'check' => ['status' => 204]],
    ], writes: true),
    'api.debts.index' => $api([$get("{$workspace}/debts")], gaps: $listGaps),
    'api.debts.store' => $api([[
        'method' => 'POST',
        'path' => "{$workspace}/debts",
        'body' => [
            'direction' => 'owed_to_me', 'party' => '{party}', 'title' => 'k6 debt', 'amount' => '500', 'currency' => 'EGP',
            'started_on' => '{today}', 'origin' => 'existing_balance', 'installments_count' => 1, 'client_request_id' => '{uuid}',
        ],
        'check' => ['status' => 201, 'json' => 'id'],
    ]], writes: true, gaps: $listGaps),
    'api.debts.show' => $api([$get("{$workspace}/debts/{debt}", 'id')], gaps: $listGaps),
    'api.debts.payments.store' => $api([$payDebt], writes: true, gaps: $listGaps),
    'api.debt-payments.destroy' => $api([
        $unmeasured($payDebt),
        ['method' => 'DELETE', 'path' => "{$workspace}/debt-payments/{payment}", 'check' => ['status' => 204]],
    ], writes: true, gaps: $listGaps),
    'api.debts.follow-ups.store' => $api([[
        'method' => 'POST',
        'path' => "{$workspace}/debts/{debt}/follow-ups",
        'body' => ['channel' => 'call', 'note' => 'k6 follow-up'],
        'check' => ['status' => 201, 'json' => 'id'],
    ]], writes: true, gaps: $listGaps),
    'api.parties.statement' => $api([$get("{$workspace}/parties/{party}/statement", 'party.id')], gaps: $listGaps),
    'api.dashboard' => $api([$get("{$workspace}/dashboard", 'net_worth')]),

    // The filtered list used by the mixed workload (not a separate route).
    'api.transactions.filtered' => $api([$get("{$workspace}/transactions", 'data', ['kind' => 'expense', 'money_account' => '{bank_account}'])], gaps: $listGaps),

    // One scenario per main screen.
    'web.dashboard' => $web('/w/{workspace}'),
    'web.accounts' => $web('/w/{workspace}/accounts'),
    'web.categories' => $web('/w/{workspace}/categories'),
    'web.transactions' => $web('/w/{workspace}/transactions'),
    'web.transactions.show' => $web('/w/{workspace}/transactions/{transaction}'),
    'web.debts' => $web('/w/{workspace}/debts'),
    'web.debts.show' => $web('/w/{workspace}/debts/{debt}'),
    'web.parties' => $web('/w/{workspace}/parties'),
    'web.parties.statement' => $web('/w/{workspace}/parties/{party}/statement'),
    'web.members' => $web('/w/{workspace}/members'),
    'web.exchange-rates' => $web('/w/{workspace}/exchange-rates'),
    'web.ledger' => $web('/w/{workspace}/ledger'),
    'web.ledger.trial-balance' => $web('/w/{workspace}/ledger/trial-balance'),
    'web.ledger.accounts' => $web('/w/{workspace}/ledger/accounts'),
    'web.ledger.periods' => $web('/w/{workspace}/ledger/periods'),
    'web.audit' => $web('/w/{workspace}/audit'),
    'web.settings' => $web('/settings', '</html>'),

    // The headline workload: 87% reads, 13% writes, over the API so both editions get identical requests.
    'mixed.daily-use' => [
        'kind' => 'mixed',
        'auth' => 'token',
        'writes' => true,
        'load' => true,
        'gaps' => $listGaps,
        'mix' => [
            ['scenario' => 'api.dashboard', 'weight' => 35],
            ['scenario' => 'api.transactions.filtered', 'weight' => 20],
            ['scenario' => 'api.transactions.show', 'weight' => 10],
            ['scenario' => 'api.money-accounts.index', 'weight' => 10],
            ['scenario' => 'api.debts.index', 'weight' => 8],
            ['scenario' => 'api.parties.statement', 'weight' => 5],
            ['scenario' => 'api.transactions.store', 'weight' => 7],
            ['scenario' => 'api.debts.payments.store', 'weight' => 3],
            ['scenario' => 'api.transactions.update', 'weight' => 2],
        ],
    ],
];
