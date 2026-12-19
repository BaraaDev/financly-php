<?php

use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/*
| Spec 007 debts on both editions (spec 008 T087): list, record (every origin, interest model and
| frequency, idempotent replay, documents), show, payments (partial, full, advance, overpayment
| refused), payment removal and follow-ups under api/v1/workspaces/{workspace}.
| Run with `php artisan test --group=contract --filter=DebtsContract`.
*/

function debtsPath(string $workspace, string $suffix = ''): string
{
    return "/api/v1/workspaces/{$workspace}/debts{$suffix}";
}

/**
 * @param  array<string, mixed>  $bench
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function contractDebt(array $bench, array $overrides = []): array
{
    return [
        'direction' => 'owed_to_me',
        'party' => $bench['party'],
        'title' => 'Contract loan',
        'amount' => '12,000',
        'currency' => 'EGP',
        'started_on' => now()->toDateString(),
        'origin' => 'account_movement',
        'money_account' => $bench['bank_account'],
        'installments_count' => 6,
        'frequency' => 'monthly',
        'client_request_id' => (string) Str::uuid(),
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $bench
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function contractDebtPayment(array $bench, array $overrides = []): array
{
    return [
        'amount' => '2000',
        'paid_on' => now()->toDateString(),
        'money_account' => $bench['bank_account'],
        'client_request_id' => (string) Str::uuid(),
        ...$overrides,
    ];
}

it('lists and filters debts like the PHP edition', function (string $filter) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $query = match ($filter) {
        'all' => [],
        'owed to me' => ['direction' => 'owed_to_me'],
        'i owe' => ['direction' => 'i_owe'],
        'overdue' => ['status' => 'overdue'],
        'paid' => ['status' => 'paid'],
        'written off' => ['status' => 'written_off'],
        'party' => ['party' => $bench['party']],
        'party and direction' => ['party' => $bench['party'], 'direction' => 'owed_to_me'],
        'currency' => ['currency' => 'EGP'],
        'unknown party' => ['party' => 'nobody'],
    };
    $path = debtsPath($login['workspace']).($query === [] ? '' : '?'.http_build_query($query));

    (new ParityClient)->withToken($login['token'])->assertParity('GET', $path, [], 200);
})->with(['all', 'owed to me', 'i owe', 'overdue', 'paid', 'written off', 'party', 'party and direction', 'currency', 'unknown party']);

it('follows the debt cursor pages', function () {
    $login = BenchData::owner();
    $client = (new ParityClient)->withToken($login['token']);
    $path = debtsPath($login['workspace']);

    for ($page = 0; $page < 3 && $path !== null; $page++) {
        $exchange = $client->assertParity('GET', $path, [], 200);
        $next = $exchange->php->json('links.next');
        $path = $next === null ? null : str_replace($client->phpBaseUrl, '', $next);
    }
});

it('refuses bad debt filters in both languages', function (string $locale) {
    $login = BenchData::owner();

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('GET', debtsPath($login['workspace']).'?direction=sideways&status=late&currency=EGPP', [], 422);
})->with(['ar', 'en']);

it('shows a bench debt with its schedule, payments and log', function (string $locale) {
    $login = BenchData::owner();
    $debt = BenchData::workspace($login['workspace'])['debt'];

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('GET', debtsPath($login['workspace'], "/{$debt}"), [], 200);
})->with(['ar', 'en']);

it('records debts of every origin, interest model and frequency', function (string $case) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);

    $body = match ($case) {
        'existing balance, one payment' => contractDebt($bench, ['origin' => 'existing_balance', 'money_account' => null, 'installments_count' => 1, 'frequency' => null, 'due_on' => now()->addMonths(2)->toDateString()]),
        'from the account, monthly' => contractDebt($bench, ['reason' => 'Car repair', 'repayment_method' => 'Cash', 'notes' => 'Contract notes']),
        'uneven split' => contractDebt($bench, ['amount' => '10000', 'installments_count' => 3]),
        'weekly, simple monthly rate' => contractDebt($bench, ['frequency' => 'weekly', 'installments_count' => 8, 'interest_model' => 'rate', 'interest_rate' => '1.5', 'rate_period' => 'monthly', 'interest_method' => 'simple']),
        'quarterly, reducing balance' => contractDebt($bench, ['frequency' => 'quarterly', 'installments_count' => 4, 'interest_model' => 'rate', 'interest_rate' => '18', 'rate_period' => 'yearly', 'interest_method' => 'reducing_balance']),
        'yearly, fixed interest' => contractDebt($bench, ['frequency' => 'yearly', 'installments_count' => 3, 'interest_model' => 'fixed_amount', 'interest_amount' => '900.50']),
        'i owe, into the account' => contractDebt($bench, ['direction' => 'i_owe', 'title' => 'Car loan', 'first_due_on' => now()->addDays(10)->toDateString()]),
        'started in the past' => contractDebt($bench, ['started_on' => now()->subMonths(3)->startOfMonth()->toDateString(), 'installments_count' => 4]),
        'edited schedule' => contractDebt($bench, ['amount' => '3000', 'installments_count' => 2, 'schedule' => [
            ['due_on' => now()->addMonth()->toDateString(), 'principal' => '1000', 'interest' => '50'],
            ['due_on' => now()->addMonths(3)->toDateString(), 'principal' => '2000'],
        ]]),
        'usd account, egp debt' => contractDebt($bench, ['money_account' => $bench['usd_account'], 'amount' => '4850', 'account_amount' => '100']),
        'usd debt' => contractDebt($bench, ['origin' => 'existing_balance', 'money_account' => null, 'currency' => 'USD', 'amount' => '250', 'started_on' => now()->startOfMonth()->toDateString()]),
    };

    (new ParityClient)->withToken($login['token'])->assertParity('POST', debtsPath($login['workspace']), $body, 201);
})->with([
    'existing balance, one payment', 'from the account, monthly', 'uneven split', 'weekly, simple monthly rate', 'quarterly, reducing balance',
    'yearly, fixed interest', 'i owe, into the account', 'started in the past', 'edited schedule', 'usd account, egp debt', 'usd debt',
]);

it('returns the first debt when the same client request id is sent twice', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);
    $body = contractDebt($bench, ['title' => 'Contract replay']);

    $client->assertParity('POST', debtsPath($login['workspace']), $body, 201);
    $replayed = $client->assertParity('POST', debtsPath($login['workspace']), [...$body, 'amount' => '1'], 200);

    expect($replayed->php->header('Idempotent-Replayed'))->toBe('true')
        ->and($replayed->rust->header('Idempotent-Replayed'))->toBe('true');
});

it('refuses invalid debts in both languages', function (string $locale, string $case) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);

    $body = match ($case) {
        'empty' => [],
        'bad values' => contractDebt($bench, [
            'direction' => 'sideways', 'title' => str_repeat('x', 121), 'amount' => '-5', 'currency' => 'XXX', 'started_on' => 'soon',
            'origin' => 'gift', 'installments_count' => 400, 'frequency' => 'daily', 'client_request_id' => 'nope', 'reason' => str_repeat('r', 161),
        ]),
        'due before start' => contractDebt($bench, ['due_on' => now()->subDay()->toDateString(), 'first_due_on' => now()->subDays(2)->toDateString()]),
        'missing account and frequency' => contractDebt($bench, ['money_account' => null, 'frequency' => null]),
        'bad interest' => contractDebt($bench, ['interest_model' => 'rate', 'interest_rate' => '0', 'rate_period' => 'daily']),
        'bad fixed interest' => contractDebt($bench, ['interest_model' => 'fixed_amount', 'interest_amount' => '1.234']),
        'usd account without amount' => contractDebt($bench, ['money_account' => $bench['usd_account']]),
        'bad schedule rows' => contractDebt($bench, ['schedule' => [['due_on' => 'later', 'principal' => '-1'], ['principal' => 'abc', 'interest' => '-2']]]),
        'schedule that does not add up' => contractDebt($bench, ['amount' => '3000', 'schedule' => [['due_on' => now()->addMonth()->toDateString(), 'principal' => '1000']]]),
    };

    (new ParityClient)->withToken($login['token'])->withLocale($locale)
        ->assertParity('POST', debtsPath($login['workspace']), $body, 422);
})->with(['ar', 'en'])->with([
    'empty', 'bad values', 'due before start', 'missing account and frequency', 'bad interest', 'bad fixed interest',
    'usd account without amount', 'bad schedule rows', 'schedule that does not add up',
]);

it('records partial, advance and full payments, refuses overpayment and removes a payment', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);
    $workspace = $login['workspace'];

    $debt = $client->assertParity('POST', debtsPath($workspace), contractDebt($bench, ['title' => 'Contract payments', 'interest_model' => 'fixed_amount', 'interest_amount' => '600']), 201)->php->json('id');
    $payments = debtsPath($workspace, "/{$debt}/payments");

    $partial = contractDebtPayment($bench, ['amount' => '1,200', 'note' => 'Partial']);
    $first = $client->assertParity('POST', $payments, $partial, 201);
    $replayed = $client->assertParity('POST', $payments, $partial, 200);
    expect($replayed->rust->header('Idempotent-Replayed'))->toBe('true');

    $client->assertParity('POST', $payments, contractDebtPayment($bench, ['amount' => '5000']), 201);
    $client->assertParity('GET', debtsPath($workspace, "/{$debt}"), [], 200);

    foreach (['ar', 'en'] as $locale) {
        $client->withLocale($locale)->assertParity('POST', $payments, contractDebtPayment($bench, ['amount' => '99999']), 422);
    }
    $client->withLocale('en');

    $client->assertParity('POST', $payments, contractDebtPayment($bench, ['amount' => '6400']), 201);
    $client->assertParity('GET', debtsPath($workspace, "/{$debt}"), [], 200);
    $client->assertParity('POST', $payments, contractDebtPayment($bench, ['amount' => '1']), 422);

    $client->assertParity('DELETE', "/api/v1/workspaces/{$workspace}/debt-payments/{$first->php->json('id')}", [], 204);
    $client->assertParity('DELETE', "/api/v1/workspaces/{$workspace}/debt-payments/{$first->php->json('id')}", [], 404);
    $client->assertParity('GET', debtsPath($workspace, "/{$debt}"), [], 200);
    $client->assertParity('GET', debtsPath($workspace).'?status=paid', [], 200);
});

it('records a payment from an account in another currency', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);

    $debt = $client->assertParity('POST', debtsPath($login['workspace']), contractDebt($bench, ['title' => 'Contract USD payment', 'installments_count' => 2]), 201)->php->json('id');

    $client->assertParity('POST', debtsPath($login['workspace'], "/{$debt}/payments"), contractDebtPayment($bench, ['money_account' => $bench['usd_account'], 'amount' => '4850', 'account_amount' => '100']), 201);
    $client->assertParity('GET', debtsPath($login['workspace'], "/{$debt}"), [], 200);
});

it('refuses invalid payments in both languages', function (string $locale) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $debt = $bench['debt'];
    $client = (new ParityClient)->withToken($login['token'])->withLocale($locale);
    $path = debtsPath($login['workspace'], "/{$debt}/payments");

    $client->assertParity('POST', $path, [], 422);
    $client->assertParity('POST', $path, contractDebtPayment($bench, ['amount' => '1.234', 'paid_on' => 'today', 'money_account' => 'nope', 'client_request_id' => 'x', 'note' => str_repeat('n', 256)]), 422);
    $client->assertParity('POST', $path, contractDebtPayment($bench, ['money_account' => $bench['usd_account']]), 422);
})->with(['ar', 'en']);

it('logs follow-ups and refuses a past follow-up date', function (string $locale) {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token'])->withLocale($locale);

    $debt = $client->assertParity('POST', debtsPath($login['workspace']), contractDebt($bench, ['title' => 'Contract follow-up']), 201)->php->json('id');
    $path = debtsPath($login['workspace'], "/{$debt}/follow-ups");

    $client->assertParity('POST', $path, ['channel' => 'call', 'note' => 'وعد بالدفع آخر الشهر', 'next_follow_up_on' => now()->addDays(5)->toDateString()], 201);
    $client->assertParity('POST', $path, ['channel' => 'visit'], 201);
    $client->assertParity('POST', $path, ['channel' => 'pigeon', 'next_follow_up_on' => now()->subDay()->toDateString(), 'note' => str_repeat('n', 2001)], 422);
    $client->assertParity('GET', debtsPath($login['workspace'], "/{$debt}"), [], 200);
})->with(['ar', 'en']);

/**
 * Send the same multipart debt to both editions and compare the answers.
 *
 * @param  array<string, mixed>  $fields
 * @return array{0: Response, 1: Response}
 */
function postDebtWithDocument(ParityClient $client, string $token, string $path, array $fields, UploadedFile $file): array
{
    $send = fn (string $baseUrl, string $path, array $fields): Response => Http::baseUrl($baseUrl)
        ->withHeaders(['Accept' => 'application/json', 'Accept-Language' => 'en'])
        ->withToken($token)
        ->attach('documents[]', (string) file_get_contents($file->getPathname()), $file->getClientOriginalName())
        ->post($path, $fields);

    $php = $send($client->phpBaseUrl, $path, $fields);
    $rust = $send($client->rustBaseUrl, (string) $client->normalizer->toRust($path), $client->normalizer->toRust($fields));

    [$normalizedPhp, $normalizedRust] = $client->normalizer->normalizePair(ParityClient::comparable($php), ParityClient::comparable($rust));
    Assert::assertSame($normalizedPhp, $normalizedRust, "POST {$path}: the Rust edition differs from the PHP edition after normalization.");

    return [$php, $rust];
}

it('records a debt with a document and serves it', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);

    [$php, $rust] = postDebtWithDocument($client, $login['token'], debtsPath($login['workspace']), contractDebt($bench, ['title' => 'Contract document']), UploadedFile::fake()->image('contract.png', 20, 20));
    expect($php->status())->toBe(201)->and($rust->status())->toBe(201);

    $phpDocument = DB::connection('bench_php')->table('attachments')->where('attachable_type', 'App\\Models\\Debt')->latest('id')->value('ulid');
    $rustDocument = DB::connection('bench_rust')->table('attachments')->where('attachable_type', 'App\\Models\\Debt')->latest('id')->value('ulid');
    $client->normalizer->map($phpDocument, $rustDocument);

    $client->assertParity('GET', "/api/v1/workspaces/{$login['workspace']}/attachments/{$phpDocument}", [], 200);
    $client->withToken(BenchData::login('read_only')['token'])
        ->assertParity('DELETE', "/api/v1/workspaces/{$login['workspace']}/attachments/{$phpDocument}", [], 403);
});

it('applies the debt permissions and hides other workspaces', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $readOnly = BenchData::login('read_only');
    $outsider = BenchData::outsiderOf($login['workspace']);
    $path = debtsPath($login['workspace'], "/{$bench['debt']}");

    (new ParityClient)->withToken($readOnly['token'])->assertParity('GET', debtsPath($login['workspace']), [], 200);
    (new ParityClient)->withToken($readOnly['token'])->assertParity('GET', $path, [], 200);
    (new ParityClient)->withToken($readOnly['token'])->assertParity('POST', debtsPath($login['workspace']), contractDebt($bench), 403);
    (new ParityClient)->withToken($readOnly['token'])->assertParity('POST', "{$path}/payments", contractDebtPayment($bench), 403);
    (new ParityClient)->withToken($readOnly['token'])->assertParity('POST', "{$path}/follow-ups", ['channel' => 'call'], 403);
    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', $path, [], 404);
    (new ParityClient)->withToken($outsider['token'])->assertParity('GET', debtsPath($outsider['workspace'], "/{$bench['debt']}"), [], 404);
    (new ParityClient)->withToken($login['token'])->assertParity('GET', debtsPath($login['workspace'], '/01nonexistent0000000000000'), [], 404);
});
