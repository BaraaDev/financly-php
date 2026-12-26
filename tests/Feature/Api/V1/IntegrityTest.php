<?php

use App\Models\AuditRecord;
use App\Models\DebtPayment;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Workspace;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->workspace = Workspace::factory()->business()->create();
    $this->account = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('10000')->create();
    $this->category = category($this->workspace, 'groceries');
    $this->base = '/api/v1/workspaces/'.$this->workspace->ulid;
    $this->payload = [
        'kind' => 'expense', 'amount' => '1240', 'occurred_on' => now()->toDateString(),
        'money_account' => $this->account->ulid, 'category' => $this->category->ulid,
        'client_request_id' => (string) Str::uuid(), 'note' => "  إيصال\u{2028}🍎  ",
    ];
    Sanctum::actingAs($this->workspace->owner);
});

it('recovers a live transaction by key and checks its original intent before eligibility', function () {
    $path = $this->base.'/transactions';
    $lookup = $path.'?month=invalid&client_request_id='.$this->payload['client_request_id'];
    $id = $this->postJson($path, $this->payload)->assertCreated()->json('id');
    $this->postJson($path, [...$this->payload, 'amount' => 'invalid'])->assertUnprocessable();
    $this->postJson($path, [...$this->payload, 'amount' => '20'])->assertConflict()->assertJsonPath('code', 'idempotency_conflict')->assertJsonMissingPath('id');
    $this->patchJson($path.'/'.$id, [...$this->payload, 'amount' => '20', 'version' => 1])->assertOk();
    $this->account->update(['archived_at' => now()]);
    $this->category->update(['archived_at' => now()]);
    $this->postJson($path, [...$this->payload, 'amount' => '1,240.00'])->assertOk()->assertHeader('Idempotent-Replayed', 'true')->assertJsonPath('version', 2);
    $this->getJson($lookup)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.counts.all', 1);
    $this->deleteJson($path.'/'.$id, ['version' => 2])->assertNoContent();
    $this->postJson($path, $this->payload)->assertConflict()->assertJsonPath('code', 'reconciliation_required')->assertJsonMissingPath('id');
    $this->getJson($lookup)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.counts.all', 0);
});

it('binds a key to its creator and refuses legacy rows without disclosing the original', function () {
    $path = $this->base.'/transactions';
    $this->postJson($path, $this->payload)->assertCreated();
    $member = Membership::factory()->inWorkspace($this->workspace)->role('accountant')->create();
    Sanctum::actingAs($member->user);
    $this->postJson($path, $this->payload)->assertConflict()->assertJsonPath('code', 'idempotency_conflict')->assertJsonMissingPath('id');
    Transaction::query()->update(['request_fingerprint' => null]);
    $this->postJson($path, $this->payload)->assertConflict()->assertJsonPath('code', 'reconciliation_required');
});

it('records a recurring intent once and never audits the fingerprint', function () {
    $path = $this->base.'/transactions';
    $body = [...$this->payload, 'repeat' => ['frequency' => 'monthly', 'end_mode' => 'never', 'mode' => 'confirm']];
    $this->postJson($path, $body)->assertCreated()->assertJsonMissingPath('request_fingerprint');
    $body['repeat']['interval'] = 1;
    $this->postJson($path, $body)->assertOk();
    $body['repeat']['interval'] = 2;
    $this->postJson($path, $body)->assertConflict();
    $this->postJson($path, $this->payload)->assertConflict();
    expect(RecurringRule::count())->toBe(1)->and(RecurringOccurrence::count())->toBe(1)
        ->and(Transaction::sole()->request_fingerprint)->toStartWith('v1:');
    expect(AuditRecord::where('auditable_type', Transaction::class)->where('event', 'created')->sole()->new_values)->not->toHaveKey('request_fingerprint');
});

it('replays the final payment on a closed debt but refuses another debt or a new payment', function () {
    $party = Party::factory()->for($this->workspace)->create();
    $debt = lend($this->workspace, $party, '12000', $this->account, installments: 6);
    $other = lend($this->workspace, $party, '12000', $this->account, installments: 6);
    $path = $this->base.'/debts/'.$debt->ulid;
    $body = ['money_account' => $this->account->ulid, 'paid_on' => now()->toDateString(), 'amount' => '12000', 'client_request_id' => (string) Str::uuid()];
    $this->postJson($path.'/payments', $body)->assertCreated()->assertJsonPath('client_request_id', $body['client_request_id']);
    $this->getJson($path)->assertJsonPath('payments.0.client_request_id', $body['client_request_id']);
    $this->postJson($this->base.'/debts/'.$other->ulid.'/payments', $body)->assertConflict()->assertJsonPath('code', 'idempotency_conflict');
    $debt->update(['closed_reason' => 'settled']);
    $this->postJson($path.'/payments', $body)->assertOk()->assertHeader('Idempotent-Replayed', 'true');
    $this->postJson($path.'/payments', [...$body, 'client_request_id' => (string) Str::uuid()])->assertUnprocessable();
    expect(AuditRecord::where('auditable_type', DebtPayment::class)->where('event', 'created')->sole()->new_values)->not->toHaveKey('request_fingerprint');
    DebtPayment::query()->update(['request_fingerprint' => null]);
    $this->postJson($path.'/payments', $body)->assertConflict()->assertJsonPath('code', 'reconciliation_required');
});

it('rejects unsafe minor units before posting', function (string $amount) {
    $this->postJson($this->base.'/transactions', [...$this->payload, 'amount' => $amount])->assertUnprocessable()->assertJsonValidationErrors('amount');
})->with(['90071992547409.92', '9999999999999999999999999']);

it('keeps archived workspaces read only including the Shortcuts route', function () {
    $member = Membership::factory()->inWorkspace($this->workspace)->role('accountant')->create();
    $this->workspace->update(['archived_at' => now()]);
    foreach ([$this->workspace->owner, $member->user] as $user) {
        Sanctum::actingAs($user);
        $this->getJson($this->base)->assertOk();
        foreach (['transactions', 'apple-pay', 'debts', 'categories'] as $path) {
            $this->postJson($this->base.'/'.$path, [])->assertForbidden()->assertJsonPath('code', 'workspace_archived');
        }
    }
});

it('clears team context and scopes foreign transactions independently of the global scope', function () {
    $other = Workspace::factory()->personal()->create();
    $id = $this->postJson($this->base.'/transactions', $this->payload)->assertCreated()->json('id');
    expect(getPermissionsTeamId())->toBeNull();
    Sanctum::actingAs($other->owner);
    $this->getJson('/api/v1/workspaces/'.$other->ulid.'/transactions/'.$id)->assertNotFound();
    expect(getPermissionsTeamId())->toBeNull();
});

it('bounds every supplied amount including optional same-currency amounts', function () {
    $bank = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $tooLarge = '90071992547409.92';
    $this->postJson($this->base.'/transactions', [
        ...$this->payload, 'kind' => 'transfer', 'to_money_account' => $bank->ulid, 'to_amount' => $tooLarge,
    ])->assertUnprocessable()->assertJsonValidationErrors('to_amount');

    $party = Party::factory()->for($this->workspace)->create();
    $debt = lend($this->workspace, $party, '12000', $this->account);
    foreach (['amount', 'account_amount'] as $field) {
        $this->postJson($this->base.'/debts/'.$debt->ulid.'/payments', [
            'amount' => '10', 'paid_on' => now()->toDateString(), 'money_account' => $bank->ulid,
            'client_request_id' => (string) Str::uuid(), $field => $tooLarge,
        ])->assertUnprocessable()->assertJsonValidationErrors($field);
    }
});
