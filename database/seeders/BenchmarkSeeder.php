<?php

namespace Database\Seeders;

use App\Actions\Accounts\CreateMoneyAccount;
use App\Actions\Debts\CreateDebt;
use App\Actions\Debts\DebtData;
use App\Actions\Debts\RecordDebtPayment;
use App\Actions\Parties\CreateParty;
use App\Actions\Recurring\CreateRecurringRule;
use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\CategoryKind;
use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\MembershipStatus;
use App\Enums\PartyKind;
use App\Enums\PartyRole;
use App\Enums\RatePeriod;
use App\Enums\TransactionKind;
use App\Enums\WorkspaceType;
use App\Ledger\LedgerPoster;
use App\Models\Category;
use App\Models\Debt;
use App\Models\ExchangeRate;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Benchmark\DatabaseGuard;
use App\Support\Benchmark\Exceptions\UnsafeBenchmarkDatabase;
use App\Support\CurrentWorkspace;
use App\Support\Finance\Clock;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Symfony\Component\Uid\Ulid;

/**
 * The deterministic benchmark dataset (spec 008, data-model.md "Seed dataset"), written through the app's
 * actions so every posting is real. Two runs with the same scale and anchor produce identical rows,
 * apart from the bcrypt salt of the shared password hash.
 */
class BenchmarkSeeder extends Seeder
{
    public const FAKER_SEED = 20261204;

    public const PASSWORD = 'bench-password';

    public const MONTHS = 24;

    /**
     * Counts at scale 1. Users follow from the workspaces: one owner each plus the member roles below.
     */
    private const WORKSPACES = 10;

    private const PARTIES = 500;

    private const TRANSACTIONS = 100_000;

    private const RECURRING_RULES = 200;

    private const DEBTS = 1_000;

    /**
     * Installment counts cycled over the debts: about 12 per debt on average.
     */
    private const INSTALLMENT_COUNTS = [12, 12, 6, 24, 18, 1, 12, 3, 12, 20];

    /**
     * Roles given to extra members, per workspace type, so every kind of role has a bench login.
     *
     * @var array<string, list<string>>
     */
    private const MEMBER_ROLES = [
        'business' => ['business_manager', 'accountant', 'read_only'],
        'family' => ['family_member'],
        'personal' => [],
    ];

    private Generator $faker;

    private Randomizer $randomizer;

    private CarbonImmutable $anchor;

    private int $ulidSequence = 0;

    private string $passwordHash;

    /**
     * @var list<array{n: int, user: User, workspace: Workspace, role: string}>
     */
    private array $logins = [];

    public function run(): void
    {
        $this->ensureSafeDatabase();

        $scale = max(0.0001, (float) config('financly.benchmark.scale', 1));
        $anchor = config('financly.benchmark.anchor');
        $this->anchor = $anchor ? CarbonImmutable::parse($anchor)->startOfDay() : Clock::today();

        $this->deterministically(function () use ($scale): void {
            $this->call([CurrencySeeder::class, PermissionSeeder::class]);
            $this->seedDataset($scale);
        });
    }

    /**
     * Fix time, ULIDs, random strings and Faker for the duration of the seed, then restore them.
     */
    private function deterministically(callable $callback): void
    {
        $previousNow = Carbon::getTestNow();
        $connection = DB::connection();
        $wasLogging = $connection->logging();

        $this->faker = fake();
        $this->faker->seed(self::FAKER_SEED);
        $this->randomizer = new Randomizer(new Mt19937(self::FAKER_SEED));
        $this->ulidSequence = 0;
        $this->logins = [];

        Carbon::setTestNow($this->anchor->setTime(12, 0));
        Str::createUlidsUsing(fn (): Ulid => $this->nextUlid());
        Str::createRandomStringsUsing(fn (int $length): string => $this->randomizer->getBytesFromString('ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789', $length));
        $connection->disableQueryLog();

        try {
            $callback();
        } finally {
            Carbon::setTestNow($previousNow);
            Str::createUlidsNormally();
            Str::createRandomStringsNormally();
            app(CurrentWorkspace::class)->clear();

            if ($wasLogging) {
                $connection->enableQueryLog();
            }
        }
    }

    private function seedDataset(float $scale): void
    {
        $this->passwordHash = Hash::make(self::PASSWORD);

        $workspaceCount = max(1, (int) round(self::WORKSPACES * $scale));
        $parties = self::spread(max($workspaceCount, (int) round(self::PARTIES * $scale)), $workspaceCount);
        $recurring = self::spread((int) round(self::RECURRING_RULES * $scale), $workspaceCount);
        $transactions = self::spread(max(0, (int) round(self::TRANSACTIONS * $scale) - array_sum($recurring)), $workspaceCount);
        $debts = self::spread((int) round(self::DEBTS * $scale), $workspaceCount);

        $workspaces = [];

        for ($index = 0; $index < $workspaceCount; $index++) {
            $workspaces[] = $this->createWorkspace($index);
        }

        foreach ($workspaces as $index => $workspace) {
            $owner = $workspace->owner;
            app(CurrentWorkspace::class)->set($workspace, $owner->activeMembershipIn($workspace));

            $stream = 1000 * ($index + 1);

            $this->reseed($stream + 1);
            $this->seedExchangeRates($workspace, $owner);
            $this->reseed($stream + 2);
            $accounts = $this->seedAccounts($workspace, $owner);
            $this->reseed($stream + 3);
            $workspaceParties = $this->seedParties($workspace, $parties[$index]);

            $this->reseed($stream + 4);
            $this->seedTransactions($workspace, $owner, $accounts, $workspaceParties, $transactions[$index]);
            $this->reseed($stream + 5);
            $this->seedRecurringRules($workspace, $owner, $accounts, $recurring[$index]);
            $this->reseed($stream + 6);
            $this->seedDebts($workspace, $owner, $accounts, $workspaceParties, $debts[$index]);

            app(CurrentWorkspace::class)->clear();
        }

        $this->ensureTrialBalancesAreZero($workspaces);
        $this->writeTokens($workspaces, $scale);
    }

    private function createWorkspace(int $index): Workspace
    {
        $type = [WorkspaceType::Business, WorkspaceType::Family, WorkspaceType::Personal][$index % 3];
        $owner = $this->createUser();

        $workspace = app(CreateWorkspace::class)->handle($owner, $type, 'Bench '.$type->value.' '.($index + 1), 'EGP');
        $owner->forceFill(['default_workspace_id' => $workspace->id])->save();
        $this->logins[] = ['n' => $this->userNumber($owner), 'user' => $owner, 'workspace' => $workspace, 'role' => $type->ownerRole()];

        foreach (self::MEMBER_ROLES[$type->value] as $role) {
            $member = $this->createUser($workspace);

            Membership::query()->create([
                'workspace_id' => $workspace->id,
                'user_id' => $member->id,
                'role' => $role,
                'status' => MembershipStatus::Active,
                'joined_at' => now(),
            ])->syncRoleAssignment();

            $this->logins[] = ['n' => $this->userNumber($member), 'user' => $member, 'workspace' => $workspace, 'role' => $role];
        }

        return $workspace;
    }

    private function createUser(?Workspace $defaultWorkspace = null): User
    {
        $number = count($this->logins) + 1;
        $this->reseed($number);

        return User::query()->forceCreate([
            'name' => $this->faker->name(),
            'email' => "bench+{$number}@financly.test",
            'email_verified_at' => now(),
            'password' => $this->passwordHash,
            'locale' => $number % 2 === 0 ? 'en' : 'ar',
            'appearance' => 'system',
            'accountant_mode' => false,
            'default_workspace_id' => $defaultWorkspace?->id,
        ]);
    }

    /**
     * Restart Faker on a stream of its own. Faker draws from PHP's global mt_rand, which framework or
     * package code may also draw from, so each step starts from a known state instead of inheriting one.
     */
    private function reseed(int $stream): void
    {
        $this->faker->seed(self::FAKER_SEED + $stream);
    }

    private function userNumber(User $user): int
    {
        return (int) Str::between($user->email, 'bench+', '@');
    }

    /**
     * One USD and one EUR rate on the first day of each month, so foreign-currency entries dated on the 1st have a rate.
     */
    private function seedExchangeRates(Workspace $workspace, User $owner): void
    {
        for ($month = $this->firstMonth(); $month->lte($this->anchor); $month = $month->addMonth()) {
            foreach (['USD' => 45, 'EUR' => 50] as $currency => $floor) {
                ExchangeRate::query()->create([
                    'workspace_id' => $workspace->id,
                    'from_currency' => $currency,
                    'to_currency' => 'EGP',
                    'rate' => sprintf('%d.%04d', $floor + $this->faker->numberBetween(0, 4), $this->faker->numberBetween(0, 9999)),
                    'effective_on' => $month->toDateString(),
                    'created_by' => $owner->id,
                ]);
            }
        }
    }

    /**
     * @return array{bank: MoneyAccount, savings: MoneyAccount, cash: MoneyAccount, card: MoneyAccount, usd: MoneyAccount}
     */
    private function seedAccounts(Workspace $workspace, User $owner): array
    {
        $create = app(CreateMoneyAccount::class);
        $openedOn = $this->firstMonth()->subDay()->toDateString();
        $amount = fn (int $from, int $to): string => (string) $this->faker->numberBetween($from, $to);

        return [
            'bank' => $create->handle($workspace, ['kind' => 'bank', 'name' => 'Bench bank', 'institution' => 'NBE', 'currency' => 'EGP', 'opening_balance' => $amount(200_000, 800_000), 'opened_on' => $openedOn, 'low_balance' => '5000'], $owner),
            'savings' => $create->handle($workspace, ['kind' => 'savings', 'name' => 'Bench savings', 'institution' => 'CIB', 'currency' => 'EGP', 'opening_balance' => $amount(50_000, 300_000), 'opened_on' => $openedOn], $owner),
            'cash' => $create->handle($workspace, ['kind' => 'cash', 'name' => 'Bench cash', 'currency' => 'EGP', 'opening_balance' => $amount(5_000, 20_000), 'opened_on' => $openedOn], $owner),
            'card' => $create->handle($workspace, ['kind' => 'card', 'name' => 'Bench card', 'currency' => 'EGP', 'opened_on' => $openedOn, 'credit_limit' => '50000', 'payment_day' => 25], $owner),
            'usd' => $create->handle($workspace, ['kind' => 'bank', 'name' => 'Bench dollars', 'currency' => 'USD', 'opening_balance' => $amount(2_000, 10_000), 'opened_on' => $this->firstMonth()->toDateString()], $owner),
        ];
    }

    /**
     * @return list<Party>
     */
    private function seedParties(Workspace $workspace, int $count): array
    {
        $create = app(CreateParty::class);
        $roles = PartyRole::cases();
        $parties = [];

        for ($index = 0; $index < $count; $index++) {
            $isPerson = $this->faker->boolean(70);

            $parties[] = $create->handle($workspace, [
                'kind' => ($isPerson ? PartyKind::Person : PartyKind::Organization)->value,
                'name' => $isPerson ? $this->faker->name() : $this->faker->company(),
                'roles' => [$roles[$index % count($roles)]->value],
                'phone' => $this->faker->boolean(50) ? '+2010'.$this->faker->numerify('########') : null,
            ]);
        }

        return $parties;
    }

    /**
     * Income, expenses and transfers spread over the 24 months before the anchor, committed in batches.
     *
     * @param  array{bank: MoneyAccount, savings: MoneyAccount, cash: MoneyAccount, card: MoneyAccount, usd: MoneyAccount}  $accounts
     * @param  list<Party>  $parties
     */
    private function seedTransactions(Workspace $workspace, User $owner, array $accounts, array $parties, int $count): void
    {
        $record = app(RecordTransaction::class);
        $income = $this->categories($workspace, CategoryKind::Income);
        $expense = $this->categories($workspace, CategoryKind::Expense);

        for ($done = 0; $done < $count; $done += 500) {
            DB::transaction(function () use ($record, $workspace, $owner, $accounts, $parties, $income, $expense, $done, $count): void {
                for ($index = $done; $index < min($count, $done + 500); $index++) {
                    $record->handle($workspace, $this->randomTransaction($accounts, $parties, $income, $expense), $owner);
                }
            });
        }
    }

    /**
     * @param  array{bank: MoneyAccount, savings: MoneyAccount, cash: MoneyAccount, card: MoneyAccount, usd: MoneyAccount}  $accounts
     * @param  list<Party>  $parties
     * @param  list<Category>  $income
     * @param  list<Category>  $expense
     */
    private function randomTransaction(array $accounts, array $parties, array $income, array $expense): TransactionData
    {
        $roll = $this->faker->numberBetween(1, 100);
        $date = $this->randomDate();
        $party = $parties !== [] && $this->faker->boolean(30) ? $this->faker->randomElement($parties) : null;
        $description = $this->faker->sentence(3);

        if ($roll <= 60) {
            $account = $accounts[$this->faker->randomElement(['bank', 'bank', 'bank', 'bank', 'cash', 'cash', 'card', 'card', 'card', 'usd'])];

            return new TransactionData(
                kind: TransactionKind::Expense,
                occurredOn: $account->currency === 'EGP' ? $date : $date->startOfMonth(),
                amount: Money::ofMinor($account->currency === 'EGP' ? $this->faker->numberBetween(2_000, 500_000) : $this->faker->numberBetween(500, 20_000), $account->currency),
                moneyAccount: $account,
                category: $this->faker->randomElement($expense),
                party: $party,
                description: $description,
            );
        }

        if ($roll <= 85) {
            $account = $accounts[$this->faker->randomElement(['bank', 'bank', 'bank', 'savings', 'savings', 'usd'])];

            return new TransactionData(
                kind: TransactionKind::Income,
                occurredOn: $account->currency === 'EGP' ? $date : $date->startOfMonth(),
                amount: Money::ofMinor($account->currency === 'EGP' ? $this->faker->numberBetween(100_000, 3_000_000) : $this->faker->numberBetween(10_000, 200_000), $account->currency),
                moneyAccount: $account,
                category: $this->faker->randomElement($income),
                party: $party,
                description: $description,
            );
        }

        [$from, $to] = $this->faker->randomElement([['bank', 'savings'], ['bank', 'card'], ['savings', 'bank'], ['bank', 'cash'], ['bank', 'usd'], ['usd', 'bank']]);
        $egpMinor = $this->faker->numberBetween(10_000, 1_000_000);
        [$sentMinor, $receivedMinor] = match (true) {
            $to === 'usd' => [$egpMinor, intdiv($egpMinor, 48)],
            $from === 'usd' => [intdiv($egpMinor, 48), intdiv($egpMinor, 48) * 47],
            default => [$egpMinor, $egpMinor],
        };

        return new TransactionData(
            kind: TransactionKind::Transfer,
            occurredOn: $date,
            amount: Money::ofMinor($sentMinor, $accounts[$from]->currency),
            moneyAccount: $accounts[$from],
            description: $description,
            toMoneyAccount: $accounts[$to],
            toAmount: Money::ofMinor($receivedMinor, $accounts[$to]->currency),
        );
    }

    /**
     * Monthly or yearly bills that started in the last 25 days, so their next occurrence is still ahead.
     *
     * @param  array{bank: MoneyAccount, savings: MoneyAccount, cash: MoneyAccount, card: MoneyAccount, usd: MoneyAccount}  $accounts
     */
    private function seedRecurringRules(Workspace $workspace, User $owner, array $accounts, int $count): void
    {
        $create = app(CreateRecurringRule::class);
        $expense = $this->categories($workspace, CategoryKind::Expense);

        for ($index = 0; $index < $count; $index++) {
            $create->handle($workspace, new TransactionData(
                kind: TransactionKind::Expense,
                occurredOn: $this->anchor->subDays($this->faker->numberBetween(0, 25)),
                amount: Money::ofMinor($this->faker->numberBetween(10_000, 500_000), 'EGP'),
                moneyAccount: $accounts[$index % 2 === 0 ? 'bank' : 'card'],
                category: $this->faker->randomElement($expense),
                description: 'Bill '.($index + 1),
            ), [
                'frequency' => $index % 5 === 0 ? 'yearly' : 'monthly',
                'interval' => 1,
                'end_mode' => 'never',
                'mode' => $index % 2 === 0 ? 'automatic' : 'confirm',
            ], $owner);
        }
    }

    /**
     * Debts in both directions, every interest model and frequency, with payments on the installments already due.
     *
     * @param  array{bank: MoneyAccount, savings: MoneyAccount, cash: MoneyAccount, card: MoneyAccount, usd: MoneyAccount}  $accounts
     * @param  list<Party>  $parties
     */
    private function seedDebts(Workspace $workspace, User $owner, array $accounts, array $parties, int $count): void
    {
        $create = app(CreateDebt::class);
        $pay = app(RecordDebtPayment::class);

        for ($index = 0; $index < $count; $index++) {
            DB::transaction(function () use ($create, $pay, $workspace, $owner, $accounts, $parties, $index): void {
                $installments = self::INSTALLMENT_COUNTS[$index % count(self::INSTALLMENT_COUNTS)];
                $startedOn = $this->randomDate(latest: $this->anchor->subMonth());
                $principalMinor = $this->faker->numberBetween(100_000, 20_000_000);
                $fromAccount = $index % 2 === 0;

                $debt = $create->handle($workspace, new DebtData(
                    direction: $index % 3 === 0 ? DebtDirection::IOwe : DebtDirection::OwedToMe,
                    party: $parties[$index % count($parties)],
                    title: 'Bench debt '.($index + 1),
                    principal: Money::ofMinor($principalMinor, 'EGP'),
                    startedOn: $startedOn,
                    origin: $fromAccount ? DebtOrigin::AccountMovement : DebtOrigin::ExistingBalance,
                    installmentsCount: $installments,
                    frequency: $installments > 1 ? $this->frequencyFor($index) : null,
                    firstDueOn: $startedOn->addMonthNoOverflow(),
                    interest: $this->interestFor($index, $principalMinor),
                    moneyAccount: $fromAccount ? $accounts['bank'] : null,
                ), $owner);

                $this->payDueInstallments($pay, $debt, $owner, $accounts['bank']);
            });
        }
    }

    private function payDueInstallments(RecordDebtPayment $pay, Debt $debt, User $owner, MoneyAccount $account): void
    {
        foreach ($debt->installments()->get() as $installment) {
            if ($installment->due_on->gt($this->anchor)) {
                return;
            }

            $roll = $this->faker->numberBetween(1, 100);

            if ($roll > 85) {
                continue;
            }

            $next = $debt->unsetRelation('installments')->nextInstallment();

            if ($next === null) {
                return;
            }

            $amount = $roll <= 5 ? max(1, intdiv($next->remainingMinor(), 2)) : $next->remainingMinor();

            $pay->handle($debt, Money::ofMinor($amount, 'EGP'), CarbonImmutable::parse($installment->due_on->toDateString()), $account, actor: $owner);
        }
    }

    private function frequencyFor(int $index): InstallmentFrequency
    {
        return match ($index % 10) {
            3 => InstallmentFrequency::Weekly,
            6 => InstallmentFrequency::Quarterly,
            9 => InstallmentFrequency::Yearly,
            default => InstallmentFrequency::Monthly,
        };
    }

    private function interestFor(int $index, int $principalMinor): ?InterestTerms
    {
        return match ($index % 5) {
            1 => InterestTerms::rate('12', RatePeriod::Yearly, InterestMethod::Simple),
            2 => InterestTerms::rate('18', RatePeriod::Yearly, InterestMethod::ReducingBalance),
            3 => InterestTerms::fixed(intdiv($principalMinor, 10)),
            4 => InterestTerms::rate('1.5', RatePeriod::Monthly, InterestMethod::Simple),
            default => null,
        };
    }

    /**
     * @return list<Category>
     */
    private function categories(Workspace $workspace, CategoryKind $kind): array
    {
        return Category::query()
            ->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->where('kind', $kind)
            ->whereNull('archived_at')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * @param  list<Workspace>  $workspaces
     */
    private function ensureTrialBalancesAreZero(array $workspaces): void
    {
        foreach ($workspaces as $workspace) {
            $trialBalance = app(LedgerPoster::class)->trialBalance($workspace, $this->anchor->addYears(50));

            if (! $trialBalance->isBalanced()) {
                throw new RuntimeException("Benchmark seed left workspace [{$workspace->name}] unbalanced: debits {$trialBalance->totalDebit()} vs credits {$trialBalance->totalCredit()}.");
            }
        }
    }

    /**
     * One API token per bench user, plus the record keys the load scripts address, in tokens.json.
     *
     * @param  list<Workspace>  $workspaces
     */
    private function writeTokens(array $workspaces, float $scale): void
    {
        $users = array_map(fn (array $login): array => [
            'n' => $login['n'],
            'email' => $login['user']->email,
            'password' => self::PASSWORD,
            'role' => $login['role'],
            'owner' => $login['user']->id === $login['workspace']->owner_id,
            'workspace' => $login['workspace']->ulid,
            'token' => $this->tokenFor($login['user'], $login['n']),
        ], $this->logins);

        $path = (string) config('financly.benchmark.tokens_path');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode([
            'seed' => self::FAKER_SEED,
            'scale' => $scale,
            'anchor' => $this->anchor->toDateString(),
            'users' => $users,
            'workspaces' => array_map(fn (Workspace $workspace): array => $this->fixturesFor($workspace), $workspaces),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
    }

    /**
     * A Sanctum token whose random part depends only on the user's number, whatever ran before it.
     */
    private function tokenFor(User $user, int $number): string
    {
        $this->randomizer = new Randomizer(new Mt19937(self::FAKER_SEED + $number));

        return $user->createToken('benchmark')->plainTextToken;
    }

    /**
     * Stable record keys of one workspace, for path templates such as transactions/{transaction}.
     *
     * @return array<string, string|null>
     */
    private function fixturesFor(Workspace $workspace): array
    {
        $accounts = MoneyAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->orderBy('id')->get();
        $bank = $accounts->first(fn (MoneyAccount $account): bool => $account->name === 'Bench bank');
        $openDebt = Debt::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('closed_reason')
            ->with('installments')->orderBy('id')->get()
            ->sortByDesc(fn (Debt $debt): int => $debt->remaining()->getMinorAmount()->toInt())
            ->first();
        $transaction = Transaction::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->where('kind', TransactionKind::Expense)->where('money_account_id', $bank?->id)->orderByDesc('id')->first();
        $party = Party::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->orderBy('id')->first();
        $category = fn (CategoryKind $kind): ?string => Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->where('kind', $kind)->whereNull('archived_at')->orderBy('id')->value('ulid');

        return [
            'workspace' => $workspace->ulid,
            'type' => $workspace->type->value,
            'owner' => $workspace->owner->email,
            'bank_account' => $bank?->ulid,
            'savings_account' => $accounts->firstWhere('name', 'Bench savings')?->ulid,
            'cash_account' => $accounts->firstWhere('name', 'Bench cash')?->ulid,
            'usd_account' => $accounts->firstWhere('name', 'Bench dollars')?->ulid,
            'income_category' => $category(CategoryKind::Income),
            'expense_category' => $category(CategoryKind::Expense),
            'party' => $party?->ulid,
            'transaction' => $transaction?->ulid,
            'debt' => $openDebt?->ulid,
        ];
    }

    private function randomDate(?CarbonImmutable $latest = null): CarbonImmutable
    {
        $start = $this->firstMonth();
        $latest ??= $this->anchor;

        return $start->addDays($this->faker->numberBetween(0, (int) $start->diffInDays($latest)));
    }

    private function firstMonth(): CarbonImmutable
    {
        return $this->anchor->startOfMonth()->subMonths(self::MONTHS);
    }

    /**
     * Sequential ULIDs: the time part counts up from the anchor, the rest is derived from the sequence number.
     */
    private function nextUlid(): Ulid
    {
        $sequence = $this->ulidSequence++;
        $time = substr(pack('J', $this->anchor->getTimestamp() * 1000 + $sequence), 2);

        return Ulid::fromBinary($time.substr(hash('sha256', self::FAKER_SEED.':'.$sequence, true), 0, 10));
    }

    /**
     * Split a total into near-equal parts, the remainder on the first parts.
     *
     * @return list<int>
     */
    private static function spread(int $total, int $parts): array
    {
        return array_map(fn (int $index): int => intdiv($total, $parts) + ($index < $total % $parts ? 1 : 0), range(0, $parts - 1));
    }

    private function ensureSafeDatabase(): void
    {
        $database = (string) DB::connection()->getDatabaseName();

        if (! app()->runningUnitTests() && ! DatabaseGuard::allows($database)) {
            throw UnsafeBenchmarkDatabase::named($database);
        }
    }
}
