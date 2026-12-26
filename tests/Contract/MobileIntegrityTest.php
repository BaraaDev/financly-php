<?php

use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

it('compares the selected response headers even when both bodies match', function (string $header, string $value) {
    $response = Http::response([], 200, [$header => $value])->wait();

    expect(ParityClient::comparable(new Response($response), [$header]))
        ->not->toEqual(ParityClient::comparable(new Response(Http::response([])->wait()), [$header]));
})->with(['replay' => ['Idempotent-Replayed', 'true'], 'private file' => ['Cache-Control', 'max-age=0, no-store, private']]);

it('preserves the mobile profile, transaction and debt response projections on both editions', function () {
    $login = BenchData::owner();
    $client = (new ParityClient)->withToken($login['token']);
    $base = "/api/v1/workspaces/{$login['workspace']}";
    $bench = BenchData::workspace($login['workspace']);
    $fixtures = json_decode(file_get_contents(__DIR__.'/mobile_v1.json'), true, flags: JSON_THROW_ON_ERROR);

    foreach (['profile' => '/api/v1/me', 'transaction' => $base.'/transactions/'.$bench['transaction'], 'debt' => $base.'/debts/'.$bench['debt']] as $name => $path) {
        $result = $client->assertParity('GET', $path, [], 200);
        foreach ([$result->php, $result->rust] as $response) {
            foreach (Arr::dot($fixtures[$name]) as $field => $example) {
                expect(Arr::has($response->json(), $field))->toBeTrue($field);
                expect(get_debug_type($response->json($field)))->toBe(get_debug_type($example), $field);
            }
        }
    }
});

it('compares keyed delivery and conflict outcomes without normalizing the replay header away', function () {
    $login = BenchData::owner();
    $client = (new ParityClient)->withToken($login['token']);
    $path = "/api/v1/workspaces/{$login['workspace']}/transactions";
    $bench = BenchData::workspace($login['workspace']);
    $body = [
        'kind' => 'expense', 'occurred_on' => now()->toDateString(), 'amount' => '12.50',
        'category' => $bench['expense_category'], 'money_account' => $bench['bank_account'],
        'client_request_id' => (string) Str::uuid(),
    ];
    $created = $client->assertParity('POST', $path, $body, 201);
    $fingerprint = fn (string $edition): ?string => DB::connection('bench_'.$edition)->table('transactions')
        ->where('client_request_id', $body['client_request_id'])->value('request_fingerprint');
    expect($fingerprint('php') !== null && $fingerprint('php') === $fingerprint('rust'))->toBeTrue();
    $repeat = $client->assertParity('POST', $path, $body, 200);
    foreach (['php', 'rust'] as $edition) {
        expect($repeat->$edition->header('Idempotent-Replayed'))->toBe('true')
            ->and($repeat->$edition->json('id'))->toBe($created->$edition->json('id'));
    }
    $client->assertParity('POST', $path, [...$body, 'amount' => '15'], 409);
    $client->assertParity('GET', $path, ['client_request_id' => $body['client_request_id'], 'month' => 'invalid'], 200);
    $client->assertParity('DELETE', $path.'/'.$created->json('id'), ['version' => 1], 204);
    $client->assertParity('POST', $path, $body, 409);
    $client->assertParity('POST', $path, [...$body, 'amount' => '90071992547409.92', 'client_request_id' => (string) Str::uuid()], 422);
});

it('replays payments and exposes only the recovery key on debt detail', function () {
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $client = (new ParityClient)->withToken($login['token']);
    $base = '/api/v1/workspaces/'.$login['workspace'];
    $debt = $client->assertParity('POST', $base.'/debts', [
        'client_request_id' => (string) Str::uuid(), 'direction' => 'owed_to_me', 'party' => $bench['party'],
        'title' => 'Recovery', 'amount' => '100', 'currency' => 'EGP', 'started_on' => now()->toDateString(),
        'origin' => 'account_movement', 'money_account' => $bench['bank_account'], 'installments_count' => 1,
        'due_on' => now()->addDay()->toDateString(),
    ], 201);
    $path = $base.'/debts/'.$debt->json('id');
    $body = ['money_account' => $bench['bank_account'], 'paid_on' => now()->toDateString(), 'amount' => '100',
        'client_request_id' => (string) Str::uuid(), 'note' => "تم\u{2028}🍎"];
    $created = $client->assertParity('POST', $path.'/payments', $body, 201);
    $repeated = $client->assertParity('POST', $path.'/payments', [...$body, 'amount' => '100.00'], 200);
    expect($repeated->json('id'))->toBe($created->json('id'))
        ->and($repeated->php->header('Idempotent-Replayed'))->toBe('true')
        ->and($repeated->json())->not->toHaveKey('request_fingerprint');
    $detail = $client->assertParity('GET', $path, [], 200);
    expect($detail->json('payments.0.client_request_id'))->toBe($body['client_request_id']);
    $client->assertParity('POST', $path.'/payments', [...$body, 'amount' => '99'], 409);
    $other = BenchData::outsiderOf($login['workspace']);
    $client->withToken($other['token'])->assertBothRefuse('DELETE', '/api/v1/workspaces/'.$other['workspace'].'/debt-payments/'.$created->json('id'), [], 404);
    $client->withToken($login['token'])->assertParity('DELETE', $base.'/debt-payments/'.$created->json('id'), [], 204);
    $client->assertParity('POST', $path.'/payments', $body, 409);
});

it('alternates grants across workspaces and scopes nested records on the same worker', function () {
    $owner = BenchData::owner();
    $reader = BenchData::login('read_only');
    $other = BenchData::outsiderOf($owner['workspace']);
    $bench = BenchData::workspace($owner['workspace']);
    $client = new ParityClient;
    foreach ([$owner, $other, $reader, $other, $owner] as $login) {
        $base = '/api/v1/workspaces/'.$login['workspace'];
        $response = $client->withToken($login['token'])->assertParity('GET', $base, [], 200);
        expect($response->json('role'))->toBe($login['role']);
        if ($login === $reader || $login === $owner) {
            expect(in_array('transactions.add', $response->json('permissions'), true))->toBe($login === $owner);
        }
        if ($login === $other) {
            $client->assertBothRefuse('GET', $base.'/transactions/'.$bench['transaction'], [], 404);
            $client->assertBothRefuse('GET', $base.'/debts/'.$bench['debt'], [], 404);
        }
    }
});
