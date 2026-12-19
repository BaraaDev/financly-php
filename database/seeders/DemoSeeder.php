<?php

namespace Database\Seeders;

use App\Actions\Accounts\CreateMoneyAccount;
use App\Actions\Debts\CreateDebt;
use App\Actions\Debts\DebtData;
use App\Actions\Debts\LogFollowUp;
use App\Actions\Debts\RecordDebtPayment;
use App\Actions\Recurring\CreateRecurringRule;
use App\Actions\Recurring\ProduceDueOccurrences;
use App\Actions\Transactions\RecordTransaction;
use App\Actions\Transactions\TransactionData;
use App\Actions\Workspaces\CreateWorkspace;
use App\Enums\DebtDirection;
use App\Enums\DebtOrigin;
use App\Enums\FollowUpChannel;
use App\Enums\InstallmentFrequency;
use App\Enums\InterestMethod;
use App\Enums\RatePeriod;
use App\Enums\TransactionKind;
use App\Enums\WorkspaceType;
use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Ledger\PostingRequest;
use App\Models\Category;
use App\Models\Debt;
use App\Models\ExchangeRate;
use App\Models\LedgerAccount;
use App\Models\Membership;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Finance\InterestTerms;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Local demo data from quickstart.md. Never runs outside the local environment.
 */
class DemoSeeder extends Seeder
{
    public function run(CreateWorkspace $createWorkspace, LedgerPoster $poster): void
    {
        $owner = User::factory()->create(['name' => 'محمد علي', 'email' => 'owner@financly.test']);
        $accountant = User::factory()->create(['name' => 'رانيا فؤاد', 'email' => 'accountant@financly.test']);
        $viewer = User::factory()->create(['name' => 'ليلى علي', 'email' => 'viewer@financly.test']);

        $personal = $createWorkspace->handle($owner, WorkspaceType::Personal, 'مساحتي الشخصية', 'EGP');
        $owner->update(['default_workspace_id' => $personal->id]);
        $family = $createWorkspace->handle($owner, WorkspaceType::Family, 'عائلة علي', 'EGP');
        $store = $createWorkspace->handle($owner, WorkspaceType::Business, 'متجر النور', 'EGP');

        foreach ([$accountant, $viewer] as $user) {
            $user->update(['default_workspace_id' => $createWorkspace->handle($user, WorkspaceType::Personal, 'مساحتي الشخصية', 'EGP')->id]);
        }

        Membership::factory()->inWorkspace($store, $accountant)->role('accountant')->create();
        Membership::factory()->inWorkspace($store, $viewer)->role('read_only')->create();
        Membership::factory()->inWorkspace($family, $viewer)->role('family_member')->create();

        $ahmed = Party::query()->create(['workspace_id' => $personal->id, 'kind' => 'person', 'name' => 'أحمد سامي', 'roles' => ['contact'], 'phone' => '+201001234567']);
        Party::query()->create(['workspace_id' => $store->id, 'kind' => 'organization', 'name' => 'شركة الأمل للتوريدات', 'roles' => ['customer']]);
        Party::query()->create(['workspace_id' => $store->id, 'kind' => 'organization', 'name' => 'مناحل سيناء', 'roles' => ['supplier']]);

        $today = CarbonImmutable::today();
        $accounts = $this->seedPersonalFinances($personal, $owner, $ahmed, $today);

        $this->seedDebts($personal, $owner, $ahmed, $accounts, $today);
        $this->post($poster, $store, $owner, $today, 'رأس المال', [
            PostingLine::debit($this->account($store, 'bank'), Money::of('500000', 'EGP')),
            PostingLine::credit($this->account($store, 'opening_equity'), Money::of('500000', 'EGP')),
        ]);
    }

    /**
     * The accounts and transactions behind artboards 04, 14 and 28: six accounts, six months of income and spending,
     * transfers, a dollar income, and a monthly electricity bill that asks first.
     *
     * @return array<string, MoneyAccount>
     */
    private function seedPersonalFinances(Workspace $workspace, User $owner, Party $ahmed, CarbonImmutable $today): array
    {
        app(CurrentWorkspace::class)->set($workspace, $owner->activeMembershipIn($workspace));

        $start = $today->startOfMonth()->subMonths(5);

        foreach ([[$start, '48.50'], [$today->subDays(5), '48.50'], [$today, '47.67']] as [$day, $rate]) {
            ExchangeRate::query()->updateOrCreate(
                ['workspace_id' => $workspace->id, 'from_currency' => 'USD', 'to_currency' => 'EGP', 'effective_on' => $day->toDateString()],
                ['rate' => $rate, 'created_by' => $owner->id],
            );
        }

        $create = app(CreateMoneyAccount::class);
        $opened = $start->toDateString();
        $accounts = [
            'nbe' => $create->handle($workspace, ['kind' => 'bank', 'name' => 'البنك الأهلي · جاري', 'institution' => 'NBE', 'currency' => 'EGP', 'opening_balance' => '140000', 'opened_on' => $opened, 'low_balance' => '5000'], $owner),
            'cib' => $create->handle($workspace, ['kind' => 'savings', 'name' => 'CIB · ادخار', 'institution' => 'CIB', 'currency' => 'EGP', 'opening_balance' => '20000', 'opened_on' => $opened], $owner),
            'usd' => $create->handle($workspace, ['kind' => 'bank', 'name' => 'حساب دولاري', 'currency' => 'USD', 'opening_balance' => '1020', 'opened_on' => $opened], $owner),
            'wallet' => $create->handle($workspace, ['kind' => 'ewallet', 'name' => 'محفظة إلكترونية', 'currency' => 'EGP', 'opening_balance' => '15000', 'opened_on' => $opened, 'low_balance' => '500'], $owner),
            'cash' => $create->handle($workspace, ['kind' => 'cash', 'name' => 'نقدي', 'currency' => 'EGP', 'opening_balance' => '0', 'opened_on' => $opened], $owner),
            'card' => $create->handle($workspace, ['kind' => 'card', 'name' => 'بطاقة ائتمان · الأهلي', 'currency' => 'EGP', 'opened_on' => $opened, 'credit_limit' => '30000', 'payment_day' => 25], $owner),
        ];

        $record = app(RecordTransaction::class);
        $category = fn (string $key): Category => Category::query()->where('system_key', $key)->sole();
        $add = function (string $kind, string $account, string $amount, ?string $categoryKey, CarbonImmutable $on, string $description, ?string $to = null, ?string $toAmount = null, ?Party $party = null) use ($record, $workspace, $owner, $accounts, $category): Transaction {
            $source = $accounts[$account];
            $destination = $to !== null ? $accounts[$to] : null;

            return $record->handle($workspace, new TransactionData(
                kind: TransactionKind::from($kind),
                occurredOn: $on,
                amount: Money::of($amount, $source->currency),
                moneyAccount: $source,
                category: $categoryKey !== null ? $category($categoryKey) : null,
                party: $party,
                description: $description,
                toMoneyAccount: $destination,
                toAmount: $destination ? Money::of($toAmount ?? $amount, $destination->currency) : null,
            ), $owner);
        };

        for ($month = $start; $month->lte($today->startOfMonth()); $month = $month->addMonth()) {
            $isCurrent = $month->isSameMonth($today);
            $last = $isCurrent ? $today : $month->endOfMonth()->startOfDay();
            $day = fn (int $number): CarbonImmutable => $month->addDays(min($number, $last->day) - 1);
            $wobble = ($month->month % 3) * 600;

            $add('income', 'cib', (string) ($isCurrent ? 32000 : 30000 + $wobble), 'salary', $day(28)->min($last), 'راتب '.$month->locale('ar')->translatedFormat('F'));
            $add('income', 'nbe', (string) (6000 + $wobble), 'freelance', $day(10), 'مشروع · عمل حر');
            $add('expense', 'nbe', '8200', 'housing', $day(3), 'إيجار الشقة');
            $add('expense', 'nbe', (string) (5000 + $wobble), 'groceries', $day(12), 'سوبر ماركت');
            $add('expense', 'card', (string) (2500 + $wobble), 'restaurants', $day(14), 'مطعم · عشاء عائلي');
            $add('expense', 'wallet', '1900', 'transport', $day(16), 'مواصلات');
            $add('expense', 'nbe', '2100', 'education', $day(18), 'مصاريف دراسية');
            $add('transfer', 'nbe', '2500', null, $day(25), 'سداد البطاقة', 'card');
        }

        $add('expense', 'nbe', '1240', 'groceries', $today, 'سوبر ماركت');
        $add('expense', 'wallet', '860', 'restaurants', $today, 'مطعم · غداء عمل', party: $ahmed);
        $add('transfer', 'cib', '10000', null, $today->subDay(), 'تحويل إلى البنك الأهلي', 'nbe');
        $add('income', 'usd', '180', 'freelance', $today->subDays(5), 'مشروع تصميم · عمل حر');

        app(CreateRecurringRule::class)->handle($workspace, new TransactionData(
            kind: TransactionKind::Expense,
            occurredOn: $today->startOfMonth()->subMonth()->addDays(min(27, $today->subMonth()->daysInMonth - 1)),
            amount: Money::of('1450', 'EGP'),
            moneyAccount: $accounts['nbe'],
            category: $category('housing'),
            description: 'فاتورة الكهرباء',
        ), ['frequency' => 'monthly', 'interval' => 1, 'end_mode' => 'never', 'mode' => 'confirm'], $owner);

        app(ProduceDueOccurrences::class)->handle($today);
        app(CurrentWorkspace::class)->clear();

        return $accounts;
    }

    /**
     * The seven debts of artboard 27: lent from an account or carried over, in both directions, one overdue,
     * some partly paid, a reducing-balance car loan and follow-ups on Ahmed's loan.
     *
     * @param  array<string, MoneyAccount>  $accounts
     */
    private function seedDebts(Workspace $workspace, User $owner, Party $ahmed, array $accounts, CarbonImmutable $today): void
    {
        app(CurrentWorkspace::class)->set($workspace, $owner->activeMembershipIn($workspace));

        $party = fn (string $name, string $kind = 'person', string $role = 'contact'): Party => Party::query()->create(['workspace_id' => $workspace->id, 'kind' => $kind, 'name' => $name, 'roles' => [$role]]);
        $debt = fn (Party $party, string $title, string $amount, DebtDirection $direction, CarbonImmutable $startedOn, CarbonImmutable $firstDueOn, int $count = 1, ?MoneyAccount $account = null, ?InterestTerms $interest = null): Debt => app(CreateDebt::class)->handle($workspace, new DebtData(
            direction: $direction,
            party: $party,
            title: $title,
            principal: Money::of($amount, 'EGP'),
            startedOn: $startedOn,
            origin: $account ? DebtOrigin::AccountMovement : DebtOrigin::ExistingBalance,
            installmentsCount: $count,
            frequency: $count > 1 ? InstallmentFrequency::Monthly : null,
            firstDueOn: $firstDueOn,
            interest: $interest,
            moneyAccount: $account,
        ), $owner);
        $pay = fn (Debt $debt, CarbonImmutable $on, MoneyAccount $account) => app(RecordDebtPayment::class)->handle(
            $debt->refresh(),
            $debt->nextInstallment()->remaining('EGP'),
            $on,
            $account,
            actor: $owner,
        );

        $debt($party('كريم عادل'), 'سلفة شخصية', '10000', DebtDirection::OwedToMe, $today->subDays(40), $today->subDays(12), account: $accounts['nbe']);

        $debt($party('البنك الأهلي', 'organization', 'lender'), 'قرض السيارة', '116100', DebtDirection::IOwe, $today->subMonth(), $today->addDays(4), 18, interest: InterestTerms::rate(18, RatePeriod::Yearly, InterestMethod::ReducingBalance));

        $loan = $debt($ahmed, 'سلفة', '12000', DebtDirection::OwedToMe, $today->subMonths(2)->subDays(16), $today->subMonths(2)->addDays(6), 6, $accounts['nbe']);
        $pay($loan, $today->subMonths(2)->addDays(6), $accounts['nbe']);
        $pay($loan, $today->subMonth()->addDays(6)->min($today), $accounts['nbe']);
        app(LogFollowUp::class)->handle($loan, FollowUpChannel::Call, 'وعد بالدفع آخر الشهر بعد استلام راتبه.', $today->addDays(4), $owner);

        $phone = $debt($party('متجر الأجهزة', 'organization', 'supplier'), 'قسط الهاتف', '13350', DebtDirection::IOwe, $today->subMonths(3), $today->subMonths(3)->addDays(16), 12);
        foreach ([3, 2, 1] as $monthsAgo) {
            $pay($phone, $today->subMonths($monthsAgo)->addDays(16)->min($today), $accounts['wallet']);
        }

        $debt($party('عمر حسن', 'person', 'partner'), 'مستحقات مشروع', '18000', DebtDirection::OwedToMe, $today->subMonths(2), $today->endOfYear()->startOfDay());
        $debt($party('سلمى رضا'), 'مصروفات دفعتها عنها', '12200', DebtDirection::OwedToMe, $today->subMonth(), $today->addMonths(3));
        $debt($party('منى (أختي)', 'person', 'family'), 'مصروف مشترك', '2000', DebtDirection::IOwe, $today->subDays(20), $today->addMonths(2));

        app(CurrentWorkspace::class)->clear();
    }

    /**
     * @param  list<PostingLine>  $lines
     */
    private function post(LedgerPoster $poster, Workspace $workspace, User $actor, CarbonImmutable $on, string $description, array $lines): void
    {
        $poster->post(new PostingRequest($workspace, $on, $description, $lines, $actor));
    }

    private function account(Workspace $workspace, string $systemKey): LedgerAccount
    {
        return LedgerAccount::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('system_key', $systemKey)->sole();
    }
}
