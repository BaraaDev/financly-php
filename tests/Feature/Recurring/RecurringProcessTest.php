<?php

use App\Actions\Accounts\ArchiveMoneyAccount;
use App\Actions\Accounts\RestoreMoneyAccount;
use App\Actions\Recurring\ApproveOccurrence;
use App\Actions\Recurring\CreateRecurringRule;
use App\Actions\Recurring\ManageRule;
use App\Actions\Recurring\SkipOccurrence;
use App\Actions\Transactions\TransactionData;
use App\Enums\OccurrenceStatus;
use App\Enums\TransactionKind;
use App\Exceptions\ReplayConflict;
use App\Models\MoneyAccount;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\Workspace;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->workspace = Workspace::factory()->personal()->create();
    $this->nbe = MoneyAccount::factory()->for($this->workspace)->bank()->withOpeningBalance('50000')->create();
});

function startRule(Workspace $workspace, MoneyAccount $account, string $date, array $repeat): RecurringRule
{
    $transaction = app(CreateRecurringRule::class)->handle($workspace, new TransactionData(
        TransactionKind::Expense,
        CarbonImmutable::parse($date),
        Money::of('1450', 'EGP'),
        $account,
        category($workspace, 'housing'),
        description: 'فاتورة الكهرباء',
    ), [...['interval' => 1, 'end_mode' => 'never', 'mode' => 'automatic'], ...$repeat], $workspace->owner);

    return $transaction->recurringRule;
}

function runRecurring(string $date): void
{
    test()->artisan('financly:run-recurring', ['--date' => $date])->assertSuccessful();
}

it('records an automatic monthly entry once on its date and moves to the next month', function () {
    $rule = startRule($this->workspace, $this->nbe, '2026-09-28', ['frequency' => 'monthly']);

    expect($rule->next_due_on->toDateString())->toBe('2026-10-28')
        ->and(Transaction::query()->withoutGlobalScopes()->count())->toBe(1);

    runRecurring('2026-10-27');
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(1);

    runRecurring('2026-10-28');
    runRecurring('2026-10-28');
    runRecurring('2026-10-28');

    $transactions = Transaction::query()->withoutGlobalScopes()->orderBy('occurred_on')->get();

    expect($transactions)->toHaveCount(2)
        ->and($transactions[1]->occurred_on->toDateString())->toBe('2026-10-28')
        ->and($transactions[1]->recurring_rule_id)->toBe($rule->id)
        ->and($rule->refresh()->next_due_on->toDateString())->toBe('2026-11-28')
        ->and(RecurringOccurrence::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('waits for confirmation, then records on approval or moves on when skipped', function () {
    $rule = startRule($this->workspace, $this->nbe, '2026-09-28', ['frequency' => 'monthly', 'mode' => 'confirm']);

    runRecurring('2026-10-28');
    runRecurring('2026-10-28');

    $waiting = RecurringOccurrence::query()->withoutGlobalScopes()->waiting()->sole();
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(1);

    $transaction = app(ApproveOccurrence::class)->handle($waiting, actor: $this->workspace->owner);

    expect($transaction->occurred_on->toDateString())->toBe('2026-10-28')
        ->and($waiting->refresh()->status)->toBe(OccurrenceStatus::Recorded)
        ->and(fn () => app(ApproveOccurrence::class)->handle($waiting))->toThrow(ValidationException::class);

    runRecurring('2026-11-28');
    $next = RecurringOccurrence::query()->withoutGlobalScopes()->waiting()->sole();
    app(SkipOccurrence::class)->handle($next);

    expect($next->refresh()->status)->toBe(OccurrenceStatus::Skipped)
        ->and(Transaction::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and($rule->refresh()->next_due_on->toDateString())->toBe('2026-12-28');
});

it('catches up missed dates and stops after the last time', function () {
    $rule = startRule($this->workspace, $this->nbe, '2026-10-01', ['frequency' => 'weekly', 'end_mode' => 'after_count', 'max_occurrences' => 3]);

    runRecurring('2026-10-30');

    expect(Transaction::query()->withoutGlobalScopes()->pluck('occurred_on')->map->toDateString()->all())->toBe(['2026-10-01', '2026-10-08', '2026-10-15'])
        ->and($rule->refresh()->isFinished())->toBeTrue()
        ->and($rule->next_due_on)->toBeNull();
});

it('runs a rule on the 31st on each month\'s last day', function () {
    startRule($this->workspace, $this->nbe, '2026-10-31', ['frequency' => 'monthly']);

    runRecurring('2027-03-01');

    expect(Transaction::query()->withoutGlobalScopes()->orderBy('occurred_on')->pluck('occurred_on')->map->toDateString()->all())
        ->toBe(['2026-10-31', '2026-11-30', '2026-12-31', '2027-01-31', '2027-02-28']);
});

it('pauses a rule whose account is archived and refuses to resume until it is restored', function () {
    $rule = startRule($this->workspace, $this->nbe, '2026-09-28', ['frequency' => 'monthly']);
    app(ArchiveMoneyAccount::class)->handle($this->nbe, confirmNonZero: true);

    expect($rule->refresh())->isPaused()->toBeTrue()->pause_reason->toBe('account_archived');

    runRecurring('2026-10-28');
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(1);

    expect(fn () => app(ManageRule::class)->resume($rule))->toThrow(ValidationException::class);

    app(RestoreMoneyAccount::class)->handle($this->nbe);
    app(ManageRule::class)->resume($rule);
    runRecurring('2026-10-28');

    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('pauses during the run when the category was archived behind its back', function () {
    $rule = startRule($this->workspace, $this->nbe, '2026-09-28', ['frequency' => 'monthly']);
    category($this->workspace, 'housing')->update(['archived_at' => now()]);

    runRecurring('2026-10-28');

    expect($rule->refresh()->pause_reason)->toBe('category_archived')
        ->and(Transaction::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('leaves an automatic entry waiting when the ledger refuses it', function () {
    $usd = MoneyAccount::factory()->for($this->workspace)->bank()->inCurrency('USD')->create();
    $rule = RecurringRule::factory()->forAccount($usd)->monthly(28, '2026-10')->create();

    runRecurring('2026-10-28');

    expect(RecurringOccurrence::query()->withoutGlobalScopes()->where('recurring_rule_id', $rule->id)->sole()->status)->toBe(OccurrenceStatus::Waiting)
        ->and($rule->refresh()->next_due_on->toDateString())->toBe('2026-11-28');
});

it('runs on the configured timezone\'s day by default', function () {
    startRule($this->workspace, $this->nbe, '2026-09-30', ['frequency' => 'monthly']);
    $this->travelTo(CarbonImmutable::parse('2026-10-29 23:30', 'UTC'));

    $this->artisan('financly:run-recurring')->assertSuccessful();

    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('does not start a second rule when the request is repeated after its first entry was deleted', function () {
    $start = fn (): Transaction => app(CreateRecurringRule::class)->handle($this->workspace, new TransactionData(
        TransactionKind::Expense,
        CarbonImmutable::parse('2026-10-05'),
        Money::of('1450', 'EGP'),
        $this->nbe,
        category($this->workspace, 'housing'),
    ), ['frequency' => 'monthly', 'interval' => 1, 'end_mode' => 'never', 'mode' => 'automatic'], $this->workspace->owner, '0b7c1f40-3c2a-4b8e-9d55-6a7e2f1c0d3b');

    $first = $start();
    $first->delete();

    expect(fn () => $start())->toThrow(fn (ReplayConflict $conflict) => expect($conflict->reason)->toBe('reconciliation_required'))
        ->and(RecurringRule::query()->withoutGlobalScopes()->where('workspace_id', $this->workspace->id)->count())->toBe(1);
});
