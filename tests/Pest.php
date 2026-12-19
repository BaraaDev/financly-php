<?php

use App\Actions\Debts\CreateDebt;
use App\Actions\Debts\DebtData;
use App\Actions\Debts\RecordDebtPayment;
use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\InstallmentFrequency;
use App\Enums\TransactionKind;
use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Ledger\PostingRequest;
use App\Models\Category;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        $this->seed(CurrencySeeder::class);
    })
    ->in('Feature', 'Unit', 'Browser');

/*
| Edition parity (spec 008): real HTTP to both editions, so no database refresh and no stray-request guard.
| Excluded from the default run in phpunit.xml; run with `php artisan test --group=contract`.
*/
pest()->extend(TestCase::class)
    ->group('contract')
    ->in('Contract');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/*
|--------------------------------------------------------------------------
| Ledger helpers
|--------------------------------------------------------------------------
*/

/**
 * Resolve the workspace and membership the way EnsureWorkspaceMember does for a request.
 */
function enterAs(Workspace $workspace, User $user): void
{
    app(CurrentWorkspace::class)->set($workspace, $user->activeMembershipIn($workspace)->load('denials'));
    $user->unsetRelation('roles')->unsetRelation('permissions');
}

function ledgerAccount(Workspace $workspace, string $systemKey): LedgerAccount
{
    return LedgerAccount::query()
        ->withoutGlobalScope('workspace')
        ->where('workspace_id', $workspace->id)
        ->where('system_key', $systemKey)
        ->sole();
}

/**
 * @param  list<PostingLine>  $lines
 */
function postEntry(Workspace $workspace, array $lines, string $date = '2026-10-28', string $description = 'Test entry'): JournalEntry
{
    return app(LedgerPoster::class)->post(new PostingRequest(
        workspace: $workspace,
        postedOn: CarbonImmutable::parse($date),
        description: $description,
        lines: $lines,
        actor: $workspace->owner,
    ));
}

function egp(string $amount): Money
{
    return Money::of($amount, 'EGP');
}

/*
|--------------------------------------------------------------------------
| Transaction helpers
|--------------------------------------------------------------------------
*/

function category(Workspace $workspace, string $systemKey): Category
{
    return Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('system_key', $systemKey)->sole();
}

/**
 * Record a transaction through the real action (and so the ledger).
 */
function record(
    MoneyAccount $account,
    TransactionKind $kind,
    string $amount,
    ?Category $category = null,
    string $date = '2026-10-15',
    ?MoneyAccount $to = null,
    ?string $toAmount = null,
    ?User $actor = null,
    ?string $description = null,
): Transaction {
    $workspace = $account->workspace;

    return app(RecordTransaction::class)->handle($workspace, new TransactionData(
        kind: $kind,
        occurredOn: CarbonImmutable::parse($date),
        amount: Money::of($amount, $account->currency),
        moneyAccount: $account,
        category: $category,
        description: $description,
        toMoneyAccount: $to,
        toAmount: $to ? Money::of($toAmount ?? $amount, $to->currency) : null,
    ), $actor ?? $workspace->owner);
}

/**
 * Turn search by meaning on and answer the embeddings endpoint with the vector $vectorOf gives each text
 * (by default 1024 times 0.5, the size the PostgreSQL column accepts).
 *
 * @param  (Closure(string): list<float>)|null  $vectorOf
 */
function fakeEmbeddings(?Closure $vectorOf = null): void
{
    config(['financly.semantic_search.enabled' => true, 'financly.semantic_search.url' => 'http://embeddings.test/v1']);

    Http::fake(['embeddings.test/*' => fn (Request $request) => Http::response([
        'data' => collect($request['input'])
            ->map(fn (string $text, int $index): array => ['index' => $index, 'embedding' => $vectorOf ? $vectorOf($text) : array_fill(0, 1024, 0.5)])
            ->all(),
    ])]);
}

/*
|--------------------------------------------------------------------------
| Debt helpers
|--------------------------------------------------------------------------
*/

/**
 * Record a debt through the real action: from the account when one is given, otherwise as an existing balance.
 */
function lend(
    Workspace $workspace,
    Party $party,
    string $amount,
    ?MoneyAccount $account = null,
    DebtDirection $direction = DebtDirection::OwedToMe,
    int $installments = 1,
    string $firstDueOn = '2026-09-05',
    string $startedOn = '2026-08-20',
    ?InterestTerms $interest = null,
    ?string $clientRequestId = null,
    ?string $accountAmount = null,
    ?string $currency = null,
): Debt {
    $currency ??= $account?->currency ?? $workspace->base_currency;

    return app(CreateDebt::class)->handle($workspace, new DebtData(
        direction: $direction,
        party: $party,
        title: 'Personal loan',
        principal: Money::of($amount, $currency),
        startedOn: CarbonImmutable::parse($startedOn),
        origin: $account ? DebtOrigin::AccountMovement : DebtOrigin::ExistingBalance,
        installmentsCount: $installments,
        frequency: $installments > 1 ? InstallmentFrequency::Monthly : null,
        firstDueOn: CarbonImmutable::parse($firstDueOn),
        interest: $interest,
        moneyAccount: $account,
        accountAmount: $account && $accountAmount ? Money::of($accountAmount, $account->currency) : null,
    ), $workspace->owner, $clientRequestId);
}

function payDebt(Debt $debt, string $amount, MoneyAccount $account, string $paidOn = '2026-09-05', ?string $clientRequestId = null, ?string $accountAmount = null): DebtPayment
{
    return app(RecordDebtPayment::class)->handle(
        $debt->refresh(),
        Money::of($amount, $debt->currency),
        CarbonImmutable::parse($paidOn),
        $account,
        $accountAmount ? Money::of($accountAmount, $account->currency) : null,
        actor: $debt->workspace->owner,
        clientRequestId: $clientRequestId,
    );
}

/**
 * Debit minus credit of a system or money account in base minor units, optionally for one party only.
 */
function ledgerBalance(Workspace $workspace, string|MoneyAccount $account, ?Party $party = null): int
{
    $lines = JournalLine::query()
        ->withoutGlobalScopes()
        ->where('ledger_account_id', $account instanceof MoneyAccount ? $account->ledger_account_id : ledgerAccount($workspace, $account)->id)
        ->when($party, fn ($query) => $query->where('party_id', $party->id))
        ->get();

    return (int) ($lines->where('side.value', 'debit')->sum('base_amount_minor') - $lines->where('side.value', 'credit')->sum('base_amount_minor'));
}

/*
|--------------------------------------------------------------------------
| Browser helpers
|--------------------------------------------------------------------------
*/

/**
 * Sign in as the workspace owner with a language and appearance, then open a named route in a real browser.
 *
 * @param  array<string, mixed>  $parameters
 */
function signedInVisit(Workspace $workspace, string $routeName, array $parameters = [], string $locale = 'ar', string $appearance = 'light', ?User $user = null): mixed
{
    $user ??= $workspace->owner;
    $user->update(['locale' => $locale, 'appearance' => $appearance]);
    test()->actingAs($user);

    return visit(route($routeName, ['workspace' => $workspace, ...$parameters], absolute: false));
}

/**
 * A posting to run in a separate process. Built outside any test class, so the serialized closure needs no test code.
 */
function parallelPosting(int $workspaceId, int $index): Closure
{
    return static function () use ($workspaceId, $index): int {
        if (DB::connection()->getDatabaseName() !== 'financly_testing') {
            throw new RuntimeException('Parallel postings may only run against financly_testing.');
        }

        $account = static fn (string $key) => LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspaceId)->where('system_key', $key)->sole();

        return app(LedgerPoster::class)->post(new PostingRequest(
            workspace: Workspace::query()->findOrFail($workspaceId),
            postedOn: CarbonImmutable::parse('2026-10-28'),
            description: "Parallel {$index}",
            lines: [
                PostingLine::debit($account('bank'), Money::of((string) $index, 'EGP')),
                PostingLine::credit($account('opening_equity'), Money::of((string) $index, 'EGP')),
            ],
        ))->number;
    };
}
