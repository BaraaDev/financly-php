<?php

use App\Enums\PeriodStatus;
use App\Ledger\LedgerPoster;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-01 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->create();
    $this->ahmed = Party::factory()->for($this->workspace)->create(['name' => 'أحمد سامي']);
    $this->base = "/api/v1/workspaces/{$this->workspace->ulid}";
    Sanctum::actingAs($this->workspace->owner);
});

it('records a debt once even when the phone sends it twice', function () {
    $payload = [
        'client_request_id' => '5d4a1e2b-3c4d-4e5f-8a9b-0c1d2e3f4a5b',
        'direction' => 'owed_to_me',
        'party' => $this->ahmed->ulid,
        'title' => 'سلفة شخصية',
        'amount' => '12000',
        'currency' => 'EGP',
        'started_on' => '2026-08-20',
        'origin' => 'account_movement',
        'money_account' => $this->nbe->ulid,
        'installments_count' => 6,
        'frequency' => 'monthly',
        'first_due_on' => '2026-09-05',
    ];

    $this->postJson("{$this->base}/debts", $payload)->assertCreated()
        ->assertJsonPath('remaining.amount_minor', 1_200_000)
        ->assertJsonCount(6, 'installments');
    $this->postJson("{$this->base}/debts", $payload)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect(Debt::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('records a payment once when retried, and lists the debt with its summary', function () {
    $debt = lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 6);
    $payment = [
        'client_request_id' => '7e8f9a0b-1c2d-4e3f-9a4b-5c6d7e8f9a0b',
        'amount' => '2000',
        'paid_on' => '2026-09-05',
        'money_account' => $this->nbe->ulid,
    ];

    $this->postJson("{$this->base}/debts/{$debt->ulid}/payments", $payment)->assertCreated()->assertJsonPath('amount.amount_minor', 200_000);
    $this->postJson("{$this->base}/debts/{$debt->ulid}/payments", $payment)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

    expect(DebtPayment::query()->withoutGlobalScopes()->count())->toBe(1);

    $this->getJson("{$this->base}/debts")->assertOk()
        ->assertJsonPath('data.0.id', $debt->ulid)
        ->assertJsonPath('data.0.status', 'partially_paid')
        ->assertJsonPath('meta.summary.owed_to_me.amount_minor', 1_000_000)
        ->assertJsonPath('meta.counts.all', 1);

    $this->postJson("{$this->base}/debts/{$debt->ulid}/follow-ups", ['channel' => 'call', 'next_follow_up_on' => '2026-10-10'])->assertCreated();

    $this->getJson("{$this->base}/debts/{$debt->ulid}")->assertOk()
        ->assertJsonCount(6, 'installments')
        ->assertJsonCount(1, 'payments')
        ->assertJsonCount(1, 'follow_ups')
        ->assertJsonPath('next_follow_up_on', '2026-10-10');

    $this->getJson("{$this->base}/parties/{$this->ahmed->ulid}/statement")->assertOk()
        ->assertJsonPath('currencies.0.closing.amount_minor', 1_000_000);

    $this->deleteJson("{$this->base}/debt-payments/".DebtPayment::query()->value('ulid'))->assertNoContent();
    expect($debt->refresh()->remaining()->getMinorAmount()->toInt())->toBe(1_200_000);
});

it('refuses overpayment and closed months with the usual errors', function () {
    $debt = lend($this->workspace, $this->ahmed, '1000', $this->nbe);

    $this->postJson("{$this->base}/debts/{$debt->ulid}/payments", [
        'client_request_id' => '0a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d',
        'amount' => '1000.01',
        'paid_on' => '2026-10-01',
        'money_account' => $this->nbe->ulid,
    ])->assertUnprocessable()->assertJsonValidationErrors('amount');

    app(LedgerPoster::class)->periodFor($this->workspace, CarbonImmutable::parse('2026-09-01'))->update(['status' => PeriodStatus::Closed]);

    $this->postJson("{$this->base}/debts/{$debt->ulid}/payments", [
        'client_request_id' => '1b2c3d4e-5f6a-4b7c-8d9e-0f1a2b3c4d5e',
        'amount' => '100',
        'paid_on' => '2026-09-15',
        'money_account' => $this->nbe->ulid,
    ])->assertUnprocessable()->assertJsonPath('code', 'period_closed');
});

it('answers 403 without permission and 404 for another workspace', function () {
    $family = Workspace::factory()->family()->create();
    $reader = Membership::factory()->inWorkspace($family)->role('read_only')->create()->user;
    $debt = lend($family, Party::factory()->for($family)->create(), '100');
    Sanctum::actingAs($reader);

    $this->getJson("/api/v1/workspaces/{$family->ulid}/debts/{$debt->ulid}")->assertOk();
    $this->postJson("/api/v1/workspaces/{$family->ulid}/debts/{$debt->ulid}/follow-ups", ['channel' => 'call'])->assertForbidden();

    Sanctum::actingAs($this->workspace->owner);
    $this->getJson("{$this->base}/debts/{$debt->ulid}")->assertNotFound();
});

it('lists debts with the same number of queries however many installments they have', function () {
    $queriesFor = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("{$this->base}/debts")->assertOk();

        return count(DB::getQueryLog());
    };

    lend($this->workspace, $this->ahmed, '1200', $this->nbe, installments: 2);
    $few = $queriesFor();

    lend($this->workspace, $this->ahmed, '12000', $this->nbe, installments: 12);
    lend($this->workspace, $this->ahmed, '6000', $this->nbe, installments: 6);

    expect($queriesFor())->toBe($few);
});
