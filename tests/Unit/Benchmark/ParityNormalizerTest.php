<?php

use App\Support\Benchmark\ParityNormalizer;

it('replaces generated timestamps and tokens with typed placeholders and keeps nulls', function () {
    $normalizer = new ParityNormalizer;

    [$php, $rust] = $normalizer->normalizePair(
        ['created_at' => '2026-12-04T10:00:00Z', 'updated_at' => null, 'last_used_at' => '2026-12-04T10:00:01Z', 'token' => '7|abc'],
        ['created_at' => '2026-12-04T10:00:09Z', 'updated_at' => null, 'last_used_at' => '2026-12-04T10:00:02Z', 'token' => '7|xyz'],
    );

    expect($php)->toBe(['created_at' => '<timestamp:string>', 'updated_at' => null, 'last_used_at' => '<timestamp:string>', 'token' => '<token:string>'])
        ->and($rust)->toBe($php);
});

it('still reports a timestamp that is missing or has another type', function () {
    [$php, $rust] = (new ParityNormalizer)->normalizePair(['created_at' => '2026-12-04T10:00:00Z'], ['created_at' => null]);

    expect($rust)->not->toBe($php);
});

it('gives the records created by each edition the same placeholder', function () {
    [$php, $rust] = (new ParityNormalizer)->normalizePair(
        ['data' => ['id' => '01jphp0000000000000000000a', 'amount' => 1500, 'money_account' => ['id' => '01jshared00000000000000000']]],
        ['data' => ['id' => '01jrust000000000000000000a', 'amount' => 1500, 'money_account' => ['id' => '01jshared00000000000000000']]],
    );

    expect($php)->toBe(['data' => ['id' => '<id:string:1>', 'amount' => 1500, 'money_account' => ['id' => '01jshared00000000000000000']]])
        ->and($rust)->toBe($php);
});

it('does not hide a real difference in a business value', function () {
    [$php, $rust] = (new ParityNormalizer)->normalizePair(
        ['data' => ['id' => '01jphp0000000000000000000a', 'amount' => 1500]],
        ['data' => ['id' => '01jrust000000000000000000a', 'amount' => 1501]],
    );

    expect($rust)->not->toBe($php);
});

it('maps the PHP ID of a created record to its Rust ID in the next request of a chain', function () {
    $normalizer = new ParityNormalizer;
    $normalizer->normalizePair(['data' => ['id' => '01jphp0000000000000000000a']], ['data' => ['id' => '01jrust000000000000000000a']]);

    expect($normalizer->toRust('/api/v1/workspaces/01jshared00000000000000000/transactions/01jphp0000000000000000000a'))
        ->toBe('/api/v1/workspaces/01jshared00000000000000000/transactions/01jrust000000000000000000a')
        ->and($normalizer->toRust(['transaction' => '01jphp0000000000000000000a', 'amount' => '10.00']))
        ->toBe(['transaction' => '01jrust000000000000000000a', 'amount' => '10.00']);
});

it('maps numeric IDs only as whole path segments', function () {
    $normalizer = new ParityNormalizer;
    $normalizer->map(12, 40);

    expect($normalizer->toRust('/things/12/children/112'))->toBe('/things/40/children/112')
        ->and($normalizer->toRust(12))->toBe(40);
});

it('flags a Rust response that points at a different record than the one it created', function () {
    $normalizer = new ParityNormalizer;
    $normalizer->normalizePair(['data' => ['id' => '01jphp0000000000000000000a']], ['data' => ['id' => '01jrust000000000000000000a']]);

    [$php, $rust] = $normalizer->normalizePair(['data' => ['id' => '01jphp0000000000000000000a']], ['data' => ['id' => '01jrust000000000000000000b']]);

    expect($rust)->not->toBe($php);
});

it('normalizes base URLs, mapped IDs, signatures and UUIDs inside strings', function () {
    $normalizer = new ParityNormalizer('https://financly-dev.devs', 'http://127.0.0.1:8100');
    $normalizer->map('01jphp0000000000000000000a', '01jrust000000000000000000a');

    [$php, $rust] = $normalizer->normalizePair(
        ['location' => 'https://financly-dev.devs/api/v1/attachments/01jphp0000000000000000000a?expires=1&signature=aaa', 'request' => '0b6a3c9e-1f2d-4c5b-8a7e-9d0c1b2a3f4e'],
        ['location' => 'http://127.0.0.1:8100/api/v1/attachments/01jrust000000000000000000a?expires=2&signature=bbb', 'request' => '5e4d3c2b-1a09-4f8e-9d7c-6b5a4f3e2d1c'],
    );

    expect($php['location'])->toBe('<base-url>/api/v1/attachments/<id:1>?expires=<signature>&signature=<signature>')
        ->and($rust)->toBe($php);
});
