<?php

use App\Enums\PeriodStatus;
use App\Ledger\LedgerPoster;
use App\Models\JournalEntry;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-30 10:00', 'Africa/Cairo'));
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('10000')->create();
    $this->base = "/api/v1/workspaces/{$this->workspace->ulid}/transactions";
    Sanctum::actingAs($this->workspace->owner);
});

function expensePayload(Workspace $workspace, MoneyAccount $account, array $overrides = []): array
{
    return [
        'client_request_id' => 'b3f1c3e2-9a7d-4a6e-8a10-1f2e3d4c5b6a',
        'kind' => 'expense',
        'occurred_on' => '2026-10-30',
        'amount' => '1240.00',
        'money_account' => $account->ulid,
        'category' => category($workspace, 'groceries')->ulid,
        'description' => 'سوبر ماركت',
        ...$overrides,
    ];
}

it('records an expense once even when the phone sends it twice', function () {
    $payload = expensePayload($this->workspace, $this->nbe);

    $first = $this->postJson($this->base, $payload)
        ->assertCreated()
        ->assertJsonPath('amount', ['amount' => '1240.00', 'amount_minor' => 124000, 'currency' => 'EGP'])
        ->assertJsonPath('version', 1)
        ->assertJsonPath('can.update', true);

    $this->postJson($this->base, $payload)
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('id', $first->json('id'));

    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(JournalEntry::query()->withoutGlobalScopes()->where('kind', 'auto')->count())->toBe(1);
});

it('lets the database reject a second row with the same client request id', function () {
    $this->postJson($this->base, expensePayload($this->workspace, $this->nbe))->assertCreated();
    $existing = Transaction::query()->withoutGlobalScopes()->sole();

    expect(fn () => Transaction::query()->create([...$existing->getAttributes(), 'id' => null, 'ulid' => (string) str()->ulid()]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('refuses an outdated version with 409 and the latest transaction', function () {
    $id = $this->postJson($this->base, expensePayload($this->workspace, $this->nbe))->json('id');
    $update = expensePayload($this->workspace, $this->nbe, ['amount' => '1250.00', 'version' => 1]);

    $this->patchJson("{$this->base}/{$id}", $update)->assertOk()->assertJsonPath('version', 2)->assertJsonPath('amount.amount', '1250.00');

    $this->patchJson("{$this->base}/{$id}", [...$update, 'amount' => '1300.00'])
        ->assertStatus(409)
        ->assertJsonPath('code', 'stale_version')
        ->assertJsonPath('latest.amount.amount', '1250.00')
        ->assertJsonPath('latest.version', 2);

    $this->deleteJson("{$this->base}/{$id}?version=1")->assertStatus(409);
    $this->deleteJson("{$this->base}/{$id}?version=2")->assertNoContent();
    $this->getJson("{$this->base}/{$id}")->assertNotFound();
});

it('lists with the same filters, summary and counts as the web, and shows the history', function () {
    $nbe = $this->nbe;
    $id = $this->postJson($this->base, expensePayload($this->workspace, $nbe))->json('id');
    $this->postJson($this->base, expensePayload($this->workspace, $nbe, ['client_request_id' => (string) str()->uuid(), 'kind' => 'income', 'amount' => '32000', 'category' => category($this->workspace, 'salary')->ulid, 'description' => 'راتب']));
    $this->patchJson("{$this->base}/{$id}", expensePayload($this->workspace, $nbe, ['amount' => '1250.00', 'version' => 1]));

    $this->getJson($this->base.'?'.http_build_query(['month' => '2026-10', 'kind' => 'expense', 'q' => 'سوبر']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.summary.expenses.amount', '1250.00')
        ->assertJsonPath('meta.counts', ['all' => 1, 'income' => 0, 'expense' => 1, 'transfer' => 0])
        ->assertJsonStructure(['meta' => ['next_cursor']]);

    $this->getJson("{$this->base}/{$id}")
        ->assertOk()
        ->assertJsonCount(3, 'history')
        ->assertJsonPath('history.1.kind', 'reversal');
});

it('explains closed periods and missing rates with stable codes', function () {
    app(LedgerPoster::class)->periodFor($this->workspace, CarbonImmutable::parse('2026-09-01'))->update(['status' => PeriodStatus::Closed]);
    $usd = MoneyAccount::factory()->for($this->workspace)->bank()->inCurrency('USD')->create();

    $this->postJson($this->base, expensePayload($this->workspace, $this->nbe, ['occurred_on' => '2026-09-10']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'period_closed')
        ->assertJsonPath('reopeners', $this->workspace->owner->name);

    $this->postJson($this->base, expensePayload($this->workspace, $usd, ['client_request_id' => (string) str()->uuid(), 'amount' => '10']))
        ->assertUnprocessable()
        ->assertJsonPath('code', 'missing_exchange_rate')
        ->assertJsonPath('from', 'USD');
});

it('validates the payload like the web form', function () {
    $this->postJson($this->base, ['kind' => 'expense', 'amount' => '1.234', 'money_account' => 'nope', 'occurred_on' => 'x'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['client_request_id', 'money_account', 'category', 'occurred_on']);

    $this->postJson($this->base, expensePayload($this->workspace, $this->nbe, ['currency' => 'USD']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['currency']);
});

it('refuses members without permission exactly as the web does', function () {
    $family = Workspace::factory()->family()->create();
    $account = MoneyAccount::factory()->for($family)->bank()->create();
    $viewer = Membership::factory()->inWorkspace($family)->role('read_only')->create()->user;
    Sanctum::actingAs($viewer);

    $this->postJson("/api/v1/workspaces/{$family->ulid}/transactions", expensePayload($family, $account))->assertForbidden();
    $this->assertDatabaseMissing('transactions', ['workspace_id' => $family->id]);
    $this->assertDatabaseMissing('journal_entries', ['workspace_id' => $family->id]);

    $this->getJson("/api/v1/workspaces/{$family->ulid}/transactions")->assertOk();

    Sanctum::actingAs(User::factory()->create());
    $this->getJson("/api/v1/workspaces/{$family->ulid}/transactions")->assertNotFound();
});

it('needs a token', function () {
    $this->app['auth']->forgetGuards();

    $this->getJson($this->base)->assertUnauthorized();
    $this->postJson($this->base, [])->assertUnauthorized();
});

it('creates a recurring rule from the repeat object, and refuses repeating transfers', function () {
    $cib = MoneyAccount::factory()->for($this->workspace)->bank()->create();

    $this->postJson($this->base, expensePayload($this->workspace, $this->nbe, [
        'repeat' => ['frequency' => 'monthly', 'interval' => 1, 'end_mode' => 'after_count', 'max_occurrences' => 12, 'mode' => 'confirm'],
    ]))->assertCreated()->assertJsonPath('recurring.frequency', 'monthly');

    expect(RecurringRule::query()->withoutGlobalScopes()->sole())->max_occurrences->toBe(12);

    $this->postJson($this->base, [
        'client_request_id' => (string) str()->uuid(), 'kind' => 'transfer', 'occurred_on' => '2026-10-30', 'amount' => '100',
        'money_account' => $this->nbe->ulid, 'to_money_account' => $cib->ulid, 'repeat' => ['frequency' => 'monthly', 'end_mode' => 'never', 'mode' => 'automatic'],
    ])->assertUnprocessable()->assertJsonValidationErrors('repeat');
});
