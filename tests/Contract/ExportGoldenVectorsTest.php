<?php

use App\Actions\Accounts\CreateMoneyAccount;
use App\Actions\Debts\ForgiveDebt;
use App\Actions\Debts\WriteOffDebt;
use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Enums\DebtDirection;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\RatePeriod;
use App\Enums\TransactionKind;
use App\Ledger\LedgerPoster;
use App\Models\Debt;
use App\Models\DebtInstallment;
use App\Models\ExchangeRate;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Finance\DebtSchedule;
use App\Support\Finance\InterestTerms;
use App\Support\Finance\PaymentAllocator;
use App\Support\Search\ConceptEmbedder;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\CurrencySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/*
| Golden vectors (spec 008, contracts/parity.md "Business logic"): the PHP edition's outputs for the
| money logic, written to tests/Contract/fixtures and copied to rust/tests/fixtures, where the Rust
| tests replay them and rust/tests/golden_drift.rs fails when the two folders differ.
| Run with `php artisan test --group=contract --filter=ExportGoldenVectors`.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(CurrencySeeder::class);
    app()->setLocale('en');
    $this->travelTo(CarbonImmutable::parse('2026-10-15 12:00:00'));
});

/**
 * Write one fixture file to both editions, with stable formatting so the drift test compares bytes.
 *
 * @param  array<string, mixed>  $payload
 */
function writeGoldenVector(string $name, array $payload): void
{
    $json = json_encode(
        ['generated_by' => 'tests/Contract/ExportGoldenVectorsTest.php', 'source' => 'PHP edition (reference)', ...$payload],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
    )."\n";

    foreach ([base_path('tests/Contract/fixtures'), base_path('../rust/tests/fixtures')] as $directory) {
        File::ensureDirectoryExists($directory);
        File::put("{$directory}/{$name}.json", $json);
    }
}

/**
 * @return array{model: string, method: ?string, rate_period: ?string, rate_percent: ?string, fixed_amount_minor: ?int}
 */
function interestInput(?InterestTerms $terms): array
{
    $terms ??= InterestTerms::none();

    return [
        'model' => $terms->model->value,
        'method' => $terms->method?->value,
        'rate_period' => $terms->ratePeriod?->value,
        'rate_percent' => $terms->ratePercent !== null ? (string) $terms->ratePercent : null,
        'fixed_amount_minor' => $terms->fixedAmountMinor,
    ];
}

/**
 * Run a case and keep either its output or the exception it throws, so refusals are vectors too.
 *
 * @return array<string, mixed>
 */
function goldenOutcome(callable $case): array
{
    try {
        return ['output' => $case()];
    } catch (ValidationException $exception) {
        return ['error' => ['type' => 'validation', 'fields' => array_keys($exception->errors())]];
    } catch (Throwable $exception) {
        return ['error' => ['type' => class_basename($exception)]];
    }
}

it('exports installment schedules for every interest method and frequency', function () {
    $terms = [
        'none' => null,
        'simple-yearly-12' => InterestTerms::rate('12', RatePeriod::Yearly, InterestMethod::Simple),
        'simple-monthly-1.5' => InterestTerms::rate('1.5', RatePeriod::Monthly, InterestMethod::Simple),
        'reducing-yearly-18' => InterestTerms::rate('18', RatePeriod::Yearly, InterestMethod::ReducingBalance),
        'reducing-monthly-2' => InterestTerms::rate('2', RatePeriod::Monthly, InterestMethod::ReducingBalance),
        'reducing-zero' => InterestTerms::rate('0', RatePeriod::Yearly, InterestMethod::ReducingBalance),
        'fixed-5001' => InterestTerms::fixed(5001),
    ];

    $cases = [];

    foreach (InstallmentFrequency::cases() as $frequency) {
        foreach ($terms as $termsName => $interest) {
            $cases[] = ["{$frequency->value}-{$termsName}-1000000-EGP-x12", 1_000_000, 'EGP', 12, $frequency, '2026-01-31', $interest];
        }
    }

    $cases = [
        ...$cases,
        ['uneven-100000-x3', 100_000, 'EGP', 3, InstallmentFrequency::Monthly, '2026-01-31', null],
        ['uneven-1000-x7-weekly', 1_000, 'EGP', 7, InstallmentFrequency::Weekly, '2026-12-28', null],
        ['uneven-interest-fixed-1000-x3', 100_000, 'EGP', 3, InstallmentFrequency::Monthly, '2026-03-31', InterestTerms::fixed(1_000)],
        ['single-installment-no-frequency', 250_075, 'EGP', 1, null, '2026-05-15', null],
        ['single-installment-simple', 250_075, 'EGP', 1, null, '2026-05-15', InterestTerms::rate('12', RatePeriod::Yearly, InterestMethod::Simple)],
        ['leap-day-yearly', 999_999, 'EGP', 4, InstallmentFrequency::Yearly, '2024-02-29', null],
        ['quarterly-month-end', 1_000_001, 'EGP', 5, InstallmentFrequency::Quarterly, '2026-11-30', InterestTerms::rate('7.25', RatePeriod::Yearly, InterestMethod::Simple)],
        ['jpy-zero-decimals', 1_000_000, 'JPY', 7, InstallmentFrequency::Monthly, '2026-01-31', InterestTerms::rate('3', RatePeriod::Yearly, InterestMethod::ReducingBalance)],
        ['kwd-three-decimals', 1_234_567, 'KWD', 9, InstallmentFrequency::Monthly, '2026-01-31', InterestTerms::rate('5.5', RatePeriod::Yearly, InterestMethod::ReducingBalance)],
        ['reducing-long-360', 150_000_000, 'EGP', 360, InstallmentFrequency::Monthly, '2026-02-28', InterestTerms::rate('9.75', RatePeriod::Yearly, InterestMethod::ReducingBalance)],
        ['refused-zero-installments', 100_000, 'EGP', 0, InstallmentFrequency::Monthly, '2026-01-31', null],
        ['refused-many-without-frequency', 100_000, 'EGP', 2, null, '2026-01-31', null],
    ];

    $vectors = array_map(fn (array $case): array => [
        'name' => $case[0],
        'input' => [
            'principal_minor' => $case[1],
            'currency' => $case[2],
            'count' => $case[3],
            'frequency' => $case[4]?->value,
            'first_due_on' => $case[5],
            'interest' => interestInput($case[6]),
        ],
        ...goldenOutcome(fn (): array => array_map(fn (array $row): array => [
            'sequence' => $row['sequence'],
            'due_on' => $row['due_on']->toDateString(),
            'principal_minor' => $row['principal_minor'],
            'interest_minor' => $row['interest_minor'],
        ], DebtSchedule::generate(Money::ofMinor($case[1], $case[2]), $case[3], $case[4], CarbonImmutable::parse($case[5]), $case[6]))),
    ], $cases);

    writeGoldenVector('debt_schedules', [
        'function' => 'App\Support\Finance\DebtSchedule::generate',
        'notes' => 'Remainders go on the last installment. A null frequency is treated as monthly. Errors are {type: InvalidArgumentException}.',
        'vectors' => $vectors,
    ]);

    expect($vectors)->toHaveCount(count($cases))
        ->and(base_path('../rust/tests/fixtures/debt_schedules.json'))->toBeFile();
});

it('exports the periodic interest rate for every rate period and frequency', function () {
    $vectors = [];

    foreach (['12', '18', '1.5', '0', '33.333', '0.0001'] as $percent) {
        foreach (RatePeriod::cases() as $period) {
            foreach (InstallmentFrequency::cases() as $frequency) {
                $vectors[] = [
                    'input' => ['rate_percent' => $percent, 'rate_period' => $period->value, 'frequency' => $frequency->value],
                    'output' => (string) InterestTerms::rate($percent, $period, InterestMethod::Simple)->periodicRate($frequency),
                ];
            }
        }
    }

    writeGoldenVector('interest', [
        'function' => 'App\Support\Finance\InterestTerms::periodicRate',
        'notes' => 'A fraction with 20 decimals, rounded half-even: yearly percent / (100 x periods per year); a monthly percent is first multiplied by 12.',
        'vectors' => $vectors,
    ]);

    expect($vectors)->toHaveCount(6 * 2 * 4);
});

it('exports payment allocations and forgiveness splits', function () {
    $installments = [
        ['sequence' => 1, 'principal_minor' => 33_333, 'interest_minor' => 1_000],
        ['sequence' => 2, 'principal_minor' => 33_333, 'interest_minor' => 1_000],
        ['sequence' => 3, 'principal_minor' => 33_334, 'interest_minor' => 1_001],
    ];
    $partlyPaid = [
        ['sequence' => 1, 'principal_minor' => 50_000, 'interest_minor' => 0, 'paid_principal_minor' => 50_000],
        ['sequence' => 2, 'principal_minor' => 50_000, 'interest_minor' => 2_500, 'paid_interest_minor' => 2_500, 'paid_principal_minor' => 10_000],
        ['sequence' => 3, 'principal_minor' => 50_000, 'interest_minor' => 2_500, 'forgiven_minor' => 5_000],
    ];

    $cases = [
        ['allocate', 'interest-only-partial', $installments, 600],
        ['allocate', 'interest-then-principal-partial', $installments, 20_000],
        ['allocate', 'exact-first-installment', $installments, 34_333],
        ['allocate', 'advance-into-second', $installments, 50_000],
        ['allocate', 'full-remaining', $installments, 103_001],
        ['allocate', 'after-earlier-payments', $partlyPaid, 45_000],
        ['allocate', 'refused-over-remaining', $installments, 103_002],
        ['allocate', 'refused-zero', $installments, 0],
        ['allocate', 'refused-negative', $installments, -1],
        ['forgive', 'newest-first-partial', $installments, 10_000],
        ['forgive', 'whole-last-installment-waives-its-interest', $installments, 33_334],
        ['forgive', 'into-second-installment', $installments, 40_000],
        ['forgive', 'all-principal', $installments, 100_000],
        ['forgive', 'after-earlier-payments', $partlyPaid, 60_000],
        ['forgive', 'refused-over-remaining-principal', $installments, 100_001],
    ];

    $vectors = array_map(function (array $case): array {
        [$operation, $name, $rows, $amount] = $case;

        $debt = (new Debt)->forceFill(['currency' => 'EGP']);
        $debt->setRelation('installments', collect(array_map(fn (array $row): DebtInstallment => (new DebtInstallment)->forceFill([
            'paid_principal_minor' => 0, 'paid_interest_minor' => 0, 'forgiven_minor' => 0, 'forgiven_interest_minor' => 0, ...$row,
        ]), $rows)));

        $full = fn (array $row): array => ['paid_principal_minor' => 0, 'paid_interest_minor' => 0, 'forgiven_minor' => 0, 'forgiven_interest_minor' => 0, ...$row];

        return [
            'name' => $name,
            'operation' => $operation,
            'input' => ['currency' => 'EGP', 'amount_minor' => $amount, 'installments' => array_map($full, $rows)],
            ...goldenOutcome(fn (): array => array_map(fn (array $allocation): array => [
                'sequence' => $allocation['installment']->sequence,
                'principal_minor' => $allocation['principal_minor'],
                'interest_minor' => $allocation['interest_minor'],
            ], $operation === 'allocate' ? PaymentAllocator::allocate($debt, $amount) : PaymentAllocator::forgive($debt, $amount))),
        ];
    }, $cases);

    writeGoldenVector('payment_allocations', [
        'function' => 'App\Support\Finance\PaymentAllocator::allocate and ::forgive',
        'notes' => 'allocate: oldest installment first, interest before principal. forgive: principal from the newest installment back; an installment whose remaining principal is fully forgiven also waives its remaining interest. Refusals are {type: validation, fields: [amount]}.',
        'vectors' => $vectors,
    ]);

    expect($vectors)->toHaveCount(count($cases));
});

it('exports the postings of transactions, transfers, opening balances and every debt payment kind, and the trial balance', function () {
    $owner = User::factory()->withPersonalWorkspace()->create(['name' => 'Golden Owner']);
    $workspace = Workspace::query()->sole();
    enterAs($workspace, $owner);

    $rates = [
        ['USD', 'EGP', '2026-10-01', '48.5000000000'],
        ['USD', 'EGP', '2026-10-15', '47.6700000000'],
        ['EUR', 'EGP', '2026-10-15', '51.2345678900'],
    ];

    foreach ($rates as [$from, $to, $on, $rate]) {
        ExchangeRate::query()->create(['workspace_id' => $workspace->id, 'from_currency' => $from, 'to_currency' => $to, 'effective_on' => $on, 'rate' => $rate, 'created_by' => $owner->id]);
    }

    $ahmed = Party::query()->create(['workspace_id' => $workspace->id, 'kind' => 'person', 'name' => 'Ahmed', 'roles' => ['contact']]);
    $bank = Party::query()->create(['workspace_id' => $workspace->id, 'kind' => 'organization', 'name' => 'Lender Bank', 'roles' => ['lender']]);
    $parties = ['Ahmed' => $ahmed, 'Lender Bank' => $bank];

    $lastEntryId = 0;
    $vectors = [];
    $debtCases = [];

    /**
     * Run one operation and record every journal entry it posted, or the exception it threw.
     */
    $capture = function (string $name, array $input, callable $operation) use (&$lastEntryId, &$vectors, $workspace): mixed {
        $result = null;
        $outcome = goldenOutcome(function () use ($operation, &$result, &$lastEntryId, $workspace): array {
            $result = $operation();

            $entries = JournalEntry::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('id', '>', $lastEntryId)->orderBy('id')->get();
            $lastEntryId = (int) ($entries->max('id') ?? $lastEntryId);

            return $entries->map(fn (JournalEntry $entry): array => [
                'number' => $entry->number,
                'posted_on' => $entry->posted_on->toDateString(),
                'kind' => $entry->kind->value,
                'description' => $entry->description,
                'lines' => JournalLine::query()->withoutGlobalScopes()->where('journal_entry_id', $entry->id)->orderBy('id')->get()->map(fn (JournalLine $line): array => [
                    'account' => goldenAccountKey($line->ledger_account_id),
                    'side' => $line->side->value,
                    'amount_minor' => $line->amount_minor,
                    'currency' => $line->currency,
                    'rate' => (string) $line->rate,
                    'base_amount_minor' => $line->base_amount_minor,
                    'base_currency' => $line->base_currency,
                    'party' => $line->party_id !== null ? Party::query()->withoutGlobalScopes()->find($line->party_id)?->name : null,
                    'memo' => $line->memo,
                ])->all(),
            ])->all();
        });

        $vectors[] = ['name' => $name, 'input' => $input, ...$outcome];

        return $result;
    };

    $create = app(CreateMoneyAccount::class);
    $accountSetup = [
        'bank' => ['kind' => 'bank', 'name' => 'Bank', 'currency' => 'EGP', 'opening_balance' => '10000.55', 'opened_on' => '2026-10-01'],
        'card' => ['kind' => 'card', 'name' => 'Card', 'currency' => 'EGP', 'opening_balance' => '1500', 'opened_on' => '2026-10-01', 'credit_limit' => '20000'],
        'usd' => ['kind' => 'bank', 'name' => 'Dollars', 'currency' => 'USD', 'opening_balance' => '100.01', 'opened_on' => '2026-10-01'],
        'eur' => ['kind' => 'savings', 'name' => 'Euros', 'currency' => 'EUR', 'opening_balance' => '0', 'opened_on' => '2026-10-01'],
    ];

    /** @var array<string, MoneyAccount> $accounts */
    $accounts = [];

    foreach ($accountSetup as $key => $data) {
        $accounts[$key] = $capture("opening-balance-{$key}", ['operation' => 'create_money_account', 'account' => $key, ...$data], fn (): MoneyAccount => $create->handle($workspace, $data, $owner));
    }

    $transaction = function (string $name, TransactionKind $kind, string $account, string $amount, string $on, ?string $categoryKey = null, ?string $party = null, ?string $to = null, ?string $toAmount = null) use ($capture, $accounts, $workspace, $owner, $parties): void {
        $source = $accounts[$account];
        $destination = $to !== null ? $accounts[$to] : null;

        $capture($name, [
            'operation' => 'record_transaction',
            'kind' => $kind->value,
            'account' => $account,
            'amount' => $amount,
            'currency' => $source->currency,
            'occurred_on' => $on,
            'category' => $categoryKey,
            'party' => $party,
            'to_account' => $to,
            'to_amount' => $toAmount,
        ], fn () => app(RecordTransaction::class)->handle($workspace, new TransactionData(
            kind: $kind,
            occurredOn: CarbonImmutable::parse($on),
            amount: Money::of($amount, $source->currency),
            moneyAccount: $source,
            category: $categoryKey !== null ? category($workspace, $categoryKey) : null,
            party: $party !== null ? $parties[$party] : null,
            description: $name,
            toMoneyAccount: $destination,
            toAmount: $destination !== null ? Money::of($toAmount ?? $amount, $destination->currency) : null,
        ), $owner));
    };

    $transaction('income-egp-with-party', TransactionKind::Income, 'bank', '2500.75', '2026-10-05', 'salary', 'Ahmed');
    $transaction('expense-egp', TransactionKind::Expense, 'bank', '123.45', '2026-10-06', 'groceries');
    $transaction('expense-card', TransactionKind::Expense, 'card', '99.99', '2026-10-07', 'restaurants', 'Ahmed');
    $transaction('expense-usd-day-rate', TransactionKind::Expense, 'usd', '10.33', '2026-10-15', 'groceries');
    $transaction('income-usd-rate-of-an-earlier-day', TransactionKind::Income, 'usd', '7.01', '2026-10-01', 'freelance');
    $transaction('refused-expense-usd-without-rate', TransactionKind::Expense, 'usd', '1.00', '2026-10-09', 'groceries');
    $transaction('transfer-egp-to-egp', TransactionKind::Transfer, 'bank', '1000', '2026-10-08', to: 'card');
    $transaction('transfer-egp-to-usd', TransactionKind::Transfer, 'bank', '1000', '2026-10-09', to: 'usd', toAmount: '20.61');
    $transaction('transfer-usd-to-egp', TransactionKind::Transfer, 'usd', '5.55', '2026-10-10', to: 'bank', toAmount: '266.66');
    $transaction('transfer-usd-to-eur-neither-base', TransactionKind::Transfer, 'usd', '33.33', '2026-10-15', to: 'eur', toAmount: '31.07');

    $debt = function (string $name, string $party, string $amount, DebtDirection $direction, ?string $account = null, int $installments = 1, ?InterestTerms $interest = null, ?string $accountAmount = null, string $startedOn = '2026-10-01', string $firstDueOn = '2026-10-15') use ($capture, $accounts, $workspace, $parties, &$debtCases): Debt {
        $created = $capture($name, [
            'operation' => 'create_debt',
            'direction' => $direction->value,
            'party' => $party,
            'principal' => $amount,
            'currency' => 'EGP',
            'origin' => $account !== null ? 'account_movement' : 'existing_balance',
            'account' => $account,
            'account_amount' => $accountAmount,
            'installments_count' => $installments,
            'frequency' => $installments > 1 ? 'monthly' : null,
            'started_on' => $startedOn,
            'first_due_on' => $firstDueOn,
            'interest' => interestInput($interest),
        ], fn (): Debt => lend($workspace, $parties[$party], $amount, $account !== null ? $accounts[$account] : null, $direction, $installments, $firstDueOn, $startedOn, $interest, accountAmount: $accountAmount, currency: 'EGP'));
        $debtCases[$created->id] = $name;

        return $created;
    };

    $pay = function (string $name, Debt $debt, string $amount, string $account, string $paidOn, ?string $accountAmount = null) use ($capture, $accounts, &$debtCases): void {
        $capture($name, [
            'operation' => 'record_debt_payment',
            'debt' => $debtCases[$debt->id],
            'amount' => $amount,
            'account' => $account,
            'account_amount' => $accountAmount,
            'paid_on' => $paidOn,
        ], fn () => payDebt($debt, $amount, $accounts[$account], $paidOn, accountAmount: $accountAmount));
    };

    $lentFromBank = $debt('debt-owed-to-me-from-account-uneven', 'Ahmed', '1000', DebtDirection::OwedToMe, 'bank', 3);
    $pay('payment-principal-only-partial', $lentFromBank, '250', 'bank', '2026-10-15');

    $owedToLender = $debt('debt-i-owe-existing-balance-simple-interest', 'Lender Bank', '6000', DebtDirection::IOwe, installments: 6, interest: InterestTerms::rate('12', RatePeriod::Yearly, InterestMethod::Simple));
    $pay('payment-i-owe-interest-and-principal', $owedToLender, '1060', 'bank', '2026-10-15');

    $fixedInterest = $debt('debt-owed-to-me-fixed-interest', 'Ahmed', '2000', DebtDirection::OwedToMe, 'bank', 2, InterestTerms::fixed(30_000));
    $pay('payment-owed-to-me-interest-income', $fixedInterest, '1150', 'bank', '2026-10-15');

    $capture('forgiveness-owed-to-me-bad-debt', ['operation' => 'forgive_debt', 'debt' => $debtCases[$fixedInterest->id], 'amount' => '400', 'on' => '2026-10-15'],
        fn () => app(ForgiveDebt::class)->handle($fixedInterest->refresh(), Money::of('400', 'EGP'), CarbonImmutable::parse('2026-10-15'), actor: $owner));
    $capture('forgiveness-i-owe-other-income', ['operation' => 'forgive_debt', 'debt' => $debtCases[$owedToLender->id], 'amount' => '500', 'on' => '2026-10-15'],
        fn () => app(ForgiveDebt::class)->handle($owedToLender->refresh(), Money::of('500', 'EGP'), CarbonImmutable::parse('2026-10-15'), actor: $owner));
    $capture('write-off-remaining', ['operation' => 'write_off_debt', 'debt' => $debtCases[$lentFromBank->id], 'on' => '2026-10-15'],
        fn () => app(WriteOffDebt::class)->handle($lentFromBank->refresh(), CarbonImmutable::parse('2026-10-15'), actor: $owner));
    $pay('refused-payment-over-remaining', $fixedInterest, '999999', 'bank', '2026-10-15');

    $crossCurrency = $debt('debt-egp-from-usd-account', 'Ahmed', '970', DebtDirection::OwedToMe, 'usd', 1, accountAmount: '20');
    $pay('payment-cross-currency-principal-only', $crossCurrency, '485', 'usd', '2026-10-15', '10');

    $crossWithInterest = $debt('debt-egp-from-usd-account-with-interest', 'Ahmed', '970', DebtDirection::OwedToMe, 'usd', 1, InterestTerms::fixed(9_700), '20');
    $pay('payment-cross-currency-principal-and-interest', $crossWithInterest, '1067', 'usd', '2026-10-15', '22');

    $trialBalance = app(LedgerPoster::class)->trialBalance($workspace, CarbonImmutable::parse('2026-12-31'));

    writeGoldenVector('postings', [
        'function' => 'App\Ledger\Rules\TransactionPostingRule, App\Ledger\Rules\DebtPostingRule and App\Ledger\LedgerPoster::post, through the app actions',
        'notes' => 'Cases run in order in one workspace; later cases depend on earlier ones. Accounts are ledger system keys, or the ledger code for money-account sub-accounts. '
            .'Refusals are {type: ...}.',
        'setup' => [
            'locale' => 'en',
            'base_currency' => $workspace->base_currency,
            'workspace_type' => $workspace->type->value,
            'exchange_rates' => array_map(fn (array $rate): array => ['from' => $rate[0], 'to' => $rate[1], 'effective_on' => $rate[2], 'rate' => $rate[3]], $rates),
            'parties' => array_keys($parties),
            'accounts' => array_map(fn (MoneyAccount $account): array => ['name' => $account->name, 'kind' => $account->kind->value, 'currency' => $account->currency, 'ledger_account' => goldenAccountKey($account->ledger_account_id)], $accounts),
        ],
        'vectors' => $vectors,
    ]);

    writeGoldenVector('trial_balance', [
        'function' => 'App\Ledger\LedgerPoster::trialBalance and App\Ledger\TrialBalance',
        'notes' => 'The workspace of postings.json after all its cases, as of 2026-12-31. Rows are ordered by ledger code; balance is signed on the account\'s normal side.',
        'input' => ['fixture' => 'postings.json', 'as_of' => '2026-12-31'],
        'output' => [
            'currency' => $trialBalance->currency,
            'rows' => array_map(fn (array $row): array => [
                'account' => goldenAccountKey($row['account']->id),
                'code' => $row['account']->code,
                'type' => $row['account']->type->value,
                'debit_minor' => $row['debit_minor'],
                'credit_minor' => $row['credit_minor'],
                'balance_minor' => $trialBalance->balanceOf($row['account'])->getMinorAmount()->toInt(),
            ], $trialBalance->rows),
            'total_debit_minor' => $trialBalance->totalDebit()->getMinorAmount()->toInt(),
            'total_credit_minor' => $trialBalance->totalCredit()->getMinorAmount()->toInt(),
            'is_balanced' => $trialBalance->isBalanced(),
        ],
    ]);

    $errors = collect($vectors)->filter(fn (array $vector): bool => isset($vector['error']))->pluck('error.type', 'name')->all();

    expect($trialBalance->isBalanced())->toBeTrue()
        ->and($errors)->toBe([
            'refused-expense-usd-without-rate' => 'MissingExchangeRate',
            'refused-payment-over-remaining' => 'validation',
        ]);
});

it('exports the concepts the built-in dictionary reads in transaction texts', function () {
    $embedder = app(ConceptEmbedder::class);
    $texts = [
        'سوبر ماركت', 'مطعم · غداء عمل', 'مطعم · عشاء عائلي', 'راتب أكتوبر', 'فاتورة الكهرباء', 'إيجار الشقة', 'سداد البطاقة',
        'تحويل إلى البنك الأهلي', 'مشروع تصميم · عمل حر', 'دفع سكن 14000', 'مصاريف دراسية', 'بنزين 95 والمواصلات',
        'أوبر للمطار', 'أكل القطط', 'أكل', 'للأكل وللشرب', 'فودافون كاش', 'فاتورة فودافون', 'اشتراك الجيم', 'اشتراك نتفليكس',
        'قسط المدرسة', 'قسط العربية', 'تغيير زيت', 'زيت وسكر', 'الألعاب', 'والد', 'إِيجَار', 'چيم', 'ڤيزا', 'بالتقسيط',
        'تبرع لمستشفى 57357', 'شهادة استثمار البنك', 'دخل الاستثمار', 'ضريبة القيمة المضافة المستحقة', 'المواد الخام',
        'RESTAURANTS', 'Groceries', 'Housing and bills', 'Sales revenue', 'Cost of goods sold', 'Investment income',
        'credit cards', 'Amazon Prime', 'amazon', 'gas station', 'gas bill', 'bus', 'buses', 'x-ray', 'İstanbul trip',
        "وقود\nFuel\nالمواصلات\nTransport\nأحمد سامي", 'زعبولة 4821 xyz', '',
    ];

    writeGoldenVector('concept_embeddings', [
        'function' => 'App\Support\Search\ConceptEmbedder::conceptsIn',
        'notes' => 'The weight of each concept the built-in dictionary (resources/search/concepts.json) reads in a text; an empty object when it reads none. This export also copies the dictionary to rust/resources/search.',
        'vectors' => array_map(fn (string $text): array => ['text' => $text, 'concepts' => (object) $embedder->conceptsIn($text)], $texts),
    ]);

    File::ensureDirectoryExists(base_path('../rust/resources/search'));
    File::copy(resource_path('search/concepts.json'), base_path('../rust/resources/search/concepts.json'));

    expect($embedder->conceptsIn('سوبر ماركت'))->toBe(['groceries' => 10, 'food' => 8]);
});

/**
 * A ledger account's system key, or its code for money-account sub-accounts.
 */
function goldenAccountKey(int $ledgerAccountId): string
{
    $account = LedgerAccount::query()->withoutGlobalScopes()->findOrFail($ledgerAccountId);

    return $account->system_key ?? $account->code;
}
