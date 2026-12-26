<?php

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Tests\Contract\BenchData;
use Tests\Contract\ParityClient;

/**
 * Block both INSERTs or debt row locks after their independent key lookups.
 * Only run against the isolated two-worker bench servers, on its own (`--group=contract tests/Contract/IntegrityRaceTest.php`): either edition may
 * win a race, so the trials leave the two bench databases different. Reseed before the parity run.
 *
 * @param  list<array{string,string,string,array<string,mixed>}>  $requests
 * @return list<array{status:int,body:array<string,mixed>,replay:bool}>
 */
function raceSubmissions(Connection $db, string $barrier, array $requests): array
{
    $multi = curl_multi_init();
    $handles = [];
    $db->beginTransaction();
    try {
        $db->statement(match ($barrier) {
            'insert' => 'LOCK TABLE transactions IN SHARE MODE',
            'allocate' => 'LOCK TABLE debts IN EXCLUSIVE MODE',
            'membership' => 'LOCK TABLE memberships IN ACCESS EXCLUSIVE MODE',
            'payment lookup' => 'LOCK TABLE debt_payments IN ACCESS EXCLUSIVE MODE',
            'transaction lookup' => 'LOCK TABLE transactions IN ACCESS EXCLUSIVE MODE',
        });
        foreach ($requests as [$origin,$path,$token,$body]) {
            $handle = curl_init($origin.$path);
            curl_setopt_array($handle, [
                CURLOPT_HTTPHEADER => ['Accept: application/json', 'Content-Type: application/json', 'Authorization: Bearer '.$token],
                CURLOPT_POSTFIELDS => json_encode($body, JSON_THROW_ON_ERROR),
                CURLOPT_HEADER => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
            ]);
            curl_multi_add_handle($multi, $handle);
            $handles[] = $handle;
        }

        $deadline = microtime(true) + 10;
        do {
            curl_multi_exec($multi, $running);
            $waiting = $db->scalar('select count(distinct pid) from pg_locks where not granted and pg_backend_pid()=any(pg_blocking_pids(pid))');
            if ($waiting >= 2) {
                break;
            }
            curl_multi_select($multi, 0.005);
        } while ($running === 2 && microtime(true) < $deadline);
        $db->rollBack();
        Assert::assertSame(2, (int) $waiting, 'Both independent requests must reach the database barrier');
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.01);
        } while ($running);
        $responses = [];
        foreach ($handles as $handle) {
            $raw = curl_multi_getcontent($handle);
            $length = curl_getinfo($handle, CURLINFO_HEADER_SIZE);
            $responses[] = [
                'status' => curl_getinfo($handle, CURLINFO_HTTP_CODE),
                'body' => json_decode(substr($raw, $length), true, flags: JSON_THROW_ON_ERROR),
                'replay' => str_contains(strtolower(substr($raw, 0, $length)), 'idempotent-replayed: true'),
            ];
        }

        return $responses;
    } finally {
        $db->rollBack();
        foreach ($handles as $handle) {
            curl_multi_remove_handle($multi, $handle);
        }
    }
}

it('serializes financial intents under PostgreSQL contention', function (string $edition, string $scenario) {
    $client = new ParityClient;
    $origin = $edition === 'php' ? $client->phpBaseUrl : $client->rustBaseUrl;
    $second = $edition === 'php' ? (getenv('PHP_SECOND_BASE_URL') ?: $origin) : $origin;
    $db = DB::connection('bench_'.$edition);
    expect($db->scalar('select current_database()'))->toBe('financly_bench_'.$edition);
    $login = BenchData::owner();
    $bench = BenchData::workspace($login['workspace']);
    $base = '/api/v1/workspaces/'.$login['workspace'];
    $token = $login['token'];
    $payment = in_array($scenario, ['final', 'parent', 'competing', 'rollback'], true);
    $account = $db->table('money_accounts')->where('ulid', $bench['bank_account'])->sole();
    $balance = fn (): int => (int) $db->table('journal_lines')->where('ledger_account_id', $account->ledger_account_id)
        ->selectRaw("sum(case when side='debit' then amount_minor else -amount_minor end) as balance")->value('balance');
    $http = Http::baseUrl($origin)->acceptJson()->withToken($token);
    $newDebt = fn (): string => $http->post($base.'/debts', [
        'client_request_id' => (string) Str::uuid(), 'direction' => 'owed_to_me', 'party' => $bench['party'],
        'title' => 'Race fixture', 'amount' => '12', 'currency' => 'EGP', 'started_on' => now()->toDateString(),
        'origin' => 'account_movement', 'money_account' => $bench['bank_account'], 'installments_count' => 1,
        'due_on' => now()->addDay()->toDateString(),
    ])->throw()->json('id');
    for ($i = 0; $i < 20; $i++) {
        $key = (string) Str::uuid();
        $first = ['client_request_id' => $key, 'money_account' => $bench['bank_account'], 'amount' => '12'];
        $path = $base.'/transactions';
        if ($payment) {
            $path = $base.'/debts/'.$newDebt().'/payments';
            $first['paid_on'] = now()->toDateString();
        } else {
            $first += ['occurred_on' => now()->toDateString(), 'kind' => 'expense', 'category' => $bench['expense_category']];
        }
        if (in_array($scenario, ['recurring', 'interval'], true)) {
            $first['repeat'] = ['frequency' => 'monthly', 'end_mode' => 'never', 'mode' => 'confirm'];
        }
        $other = $first;
        $otherPath = $path;
        $otherToken = $token;
        match ($scenario) {
            'amount' => $other['amount'] = '13',
            'member' => $otherToken = BenchData::login('accountant')['token'],
            'interval' => $other['repeat']['interval'] = 2,
            'parent' => $otherPath = $base.'/debts/'.$newDebt().'/payments',
            'competing' => $other['client_request_id'] = (string) Str::uuid(),
            default => null,
        };
        $rules = $db->table('recurring_rules')->count();
        $occurrences = $db->table('recurring_occurrences')->count();
        $journal = $db->table('journal_entries')->count();
        $before = $balance();
        $requests = [[$origin, $path, $token, $first], [$second, $otherPath, $otherToken, $other]];
        if ($scenario === 'rollback') {
            $period = $db->table('financial_periods')->where('workspace_id', $account->workspace_id)
                ->where('starts_on', '<=', $first['paid_on'])->where('ends_on', '>=', $first['paid_on'])->sole();
            $periodRow = $db->table('financial_periods')->where('id', $period->id);
            $periodRow->update(['status' => 'closed']);
            try {
                $failed = raceSubmissions($db, 'allocate', $requests);
                foreach ($failed as $refusal) {
                    expect($refusal['status'])->toBe(422)->and($refusal['body']['code'])->toBe('period_closed');
                }
                expect($db->table('debt_payments')->where('client_request_id', $key)->count())->toBe(0)
                    ->and($db->table('journal_entries')->count())->toBe($journal)
                    ->and($balance())->toBe($before);
            } finally {
                $periodRow->update(['status' => $period->status]);
            }
        }
        $responses = raceSubmissions($db, $payment ? 'allocate' : 'insert', $requests);
        $expected = match ($scenario) {
            'amount','member','interval','parent' => [201, 409],
            'competing' => [201, 422],
            default => [200, 201],
        };
        $codes = array_column($responses, 'status');
        sort($codes);
        expect($codes)->toBe($expected);
        foreach ($responses as $response) {
            if ($response['status'] === 409) {
                expect($response['body']['code'])->toBe('idempotency_conflict');
                expect($response['body'])->toHaveCount(2);
            }
            if ($response['status'] === 200) {
                expect($response['replay'])->toBeTrue()->and($responses[0]['body']['id'])->toBe($responses[1]['body']['id']);
            }
        }
        $row = $db->table($payment ? 'debt_payments' : 'transactions')->whereIn('client_request_id', [$key, $other['client_request_id']])->sole();
        expect($db->table('journal_entries')->count())->toBe($journal + 1);
        $lines = $db->table('journal_lines')->where('journal_entry_id', $row->journal_entry_id);
        expect((int) (clone $lines)->where('side', 'debit')->sum('amount_minor'))->toBe((int) $row->amount_minor)
            ->and((int) (clone $lines)->where('side', 'credit')->sum('amount_minor'))->toBe((int) $row->amount_minor);
        $increment = isset($first['repeat']) ? 1 : 0;
        expect($db->table('recurring_rules')->count())->toBe($rules + $increment)
            ->and($db->table('recurring_occurrences')->count())->toBe($occurrences + $increment);
        expect($balance())->toBe($before + ($payment ? 1 : -1) * (int) $row->amount_minor);
        if ($payment) {
            expect((int) $db->table('debt_payment_allocations')->where('debt_payment_id', $row->id)->sole()->principal_minor)->toBe(1200);
            expect((int) $db->table('debt_installments')->where('debt_id', $row->debt_id)->sole()->paid_principal_minor)->toBe(1200);
        }

        if (! in_array($scenario, ['expense', 'final'], true)) {
            continue;
        }

        $table = $payment ? 'debt_payments' : 'transactions';
        $saved = $db->table($table)->where('id', $row->id);
        $barrier = $payment ? 'payment lookup' : 'transaction lookup';
        $check = function (string $lock, int $status, ?string $code = null) use ($db, $requests, $row, $balance, $payment): void {
            $prior = $balance();
            $entries = $db->table('journal_entries')->count();
            foreach (raceSubmissions($db, $lock, $requests) as $retry) {
                expect($retry['status'])->toBe($status);
                if ($status === 200) {
                    expect($retry['replay'])->toBeTrue()->and($retry['body']['id'])->toBe($row->ulid);
                    if (! $payment) {
                        expect($retry['body']['version'])->toBe(2);
                    }
                } else {
                    expect($retry['body'])->not->toHaveKey('id');
                }
                if ($code !== null) {
                    expect($retry['body']['code'])->toBe($code);
                }
            }
            expect($balance())->toBe($prior)->and($db->table('journal_entries')->count())->toBe($entries);
        };

        if ($payment) {
            $debtRow = $db->table('debts')->where('id', $row->debt_id);
            $original = $debtRow->value('closed_reason');
            $debtRow->update(['closed_reason' => 'settled']);
            try {
                $check($barrier, 200);
                expect($http->post($path, [...$first, 'client_request_id' => (string) Str::uuid()])->status())->toBe(422);
            } finally {
                $debtRow->update(['closed_reason' => $original]);
            }
        } else {
            $http->patch($path.'/'.$row->ulid, [...$first, 'amount' => '8', 'version' => 1])->throw();
            expect($balance())->toBe($before - 800)->and($db->table('journal_entries')->count())->toBe($journal + 3);
            $check($barrier, 200);
        }
        expect($db->table($table)->where('id', $row->id)->value('request_fingerprint') === $row->request_fingerprint)->toBeTrue();
        $membership = $db->table('memberships')->where('user_id', $row->created_by)->where('workspace_id', $row->workspace_id);
        $status = $membership->sole()->status;
        $membership->update(['status' => 'removed']);
        try {
            $check('membership', 404);
        } finally {
            $membership->update(['status' => $status]);
        }
        $saved->update(['request_fingerprint' => null]);
        try {
            $check($barrier, 409, 'reconciliation_required');
        } finally {
            $saved->update(['request_fingerprint' => $row->request_fingerprint]);
        }
        if ($payment) {
            $http->delete($base.'/debt-payments/'.$row->ulid)->throw();
        } else {
            $http->delete($path.'/'.$row->ulid, ['version' => 2])->throw();
        }
        expect($balance())->toBe($before)->and($db->table('journal_entries')->count())->toBe($journal + ($payment ? 2 : 4))
            ->and($db->table($table)->where('id', $row->id)->value('request_fingerprint') === $row->request_fingerprint)->toBeTrue();
        $check($barrier, 409, 'reconciliation_required');
    }
})->with(['php', 'rust'])->with(['expense', 'amount', 'member', 'interval', 'recurring', 'final', 'parent', 'competing', 'rollback'])->group('race');
