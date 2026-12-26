<?php

use App\Support\Finance\RequestFingerprint;
use Illuminate\Database\UniqueConstraintViolationException;

it('encodes canonical UTF-8 byte lengths and distinguishes each field', function () {
    foreach (json_decode(file_get_contents(base_path('tests/Contract/request_fingerprints.json')), true, flags: JSON_THROW_ON_ERROR) as $case) {
        expect(RequestFingerprint::encode($case['fields']))->toBe($case['expected']);
        foreach (array_keys($case['fields']) as $index) {
            $changed = $case['fields'];
            $changed[$index] .= 'x';
            expect(RequestFingerprint::encode($changed))->not->toBe($case['expected']);
        }
    }
});

it('never interprets a different constraint as a replay key', function (string $table) {
    $cause = new PDOException;
    $cause->errorInfo = ['23505', 7, "duplicate key value violates unique constraint \"{$table}_ulid_unique\"\nDETAIL: \"{$table}_workspace_id_client_request_id_unique\""];
    $error = new UniqueConstraintViolationException('pgsql', 'insert', [], $cause);
    expect(RequestFingerprint::isKeyViolation($error, $table))->toBeFalse();
})->with(['transactions', 'debt_payments']);
