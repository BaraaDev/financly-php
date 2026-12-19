<?php

namespace App\Actions\Accounts;

use App\Enums\EntryKind;
use App\Enums\MoneyAccountKind;
use App\Ledger\ChartOfAccounts\SubAccounts;
use App\Ledger\LedgerPoster;
use App\Ledger\PostingLine;
use App\Ledger\PostingRequest;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Finance\Clock;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CreateMoneyAccount
{
    public function __construct(private LedgerPoster $poster) {}

    /**
     * Create the account, its ledger sub-account and its opening entry (FR-001, specs/004 contracts/posting-rules.md).
     *
     * @param  array{kind: string, name: string, currency: string, opening_balance?: ?string, institution?: ?string, opened_on?: ?string, low_balance?: ?string, credit_limit?: ?string, payment_day?: ?int}  $data
     */
    public function handle(Workspace $workspace, array $data, ?User $actor = null): MoneyAccount
    {
        return DB::transaction(function () use ($workspace, $data, $actor): MoneyAccount {
            $kind = MoneyAccountKind::from($data['kind']);
            $currency = $data['currency'];

            $group = LedgerAccount::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->where('system_key', $kind->groupKey())
                ->sole();

            $account = MoneyAccount::query()->create([
                'workspace_id' => $workspace->id,
                'kind' => $kind,
                'name' => $data['name'],
                'institution' => $data['institution'] ?? null,
                'currency' => $currency,
                'ledger_account_id' => SubAccounts::create($group, $data['name'], $data['name'], $currency)->id,
                'opening_balance_minor' => self::minor($data['opening_balance'] ?? null, $currency) ?? 0,
                'opened_on' => $data['opened_on'] ?? Clock::today()->toDateString(),
                'low_balance_minor' => $kind->isLiability() ? null : self::minor($data['low_balance'] ?? null, $currency),
                'credit_limit_minor' => $kind->isLiability() ? self::minor($data['credit_limit'] ?? null, $currency) : null,
                'payment_day' => $kind->isLiability() ? ($data['payment_day'] ?? null) : null,
                'sort_order' => MoneyAccount::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->count(),
                'created_by' => $actor?->id,
            ]);

            $this->postOpeningBalance($account, $actor);

            return $account;
        });
    }

    /**
     * Assets: debit the account, credit opening balances. Cards: the opening amount is owed, so the sides swap.
     */
    public function postOpeningBalance(MoneyAccount $account, ?User $actor = null): void
    {
        if ($account->opening_balance_minor <= 0) {
            return;
        }

        $workspace = $account->workspace;
        $amount = Money::ofMinor($account->opening_balance_minor, $account->currency);
        $equity = LedgerAccount::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)
            ->where('system_key', 'opening_equity')
            ->sole();
        $ledgerAccount = $account->ledgerAccount()->withoutGlobalScope('workspace')->sole();

        $lines = $account->kind->isLiability()
            ? [PostingLine::debit($equity, $amount), PostingLine::credit($ledgerAccount, $amount)]
            : [PostingLine::debit($ledgerAccount, $amount), PostingLine::credit($equity, $amount)];

        $this->poster->post(new PostingRequest(
            workspace: $workspace,
            postedOn: CarbonImmutable::parse($account->opened_on->toDateString()),
            description: __('accounts.opening_entry', ['name' => $account->name]),
            lines: $lines,
            actor: $actor,
            kind: EntryKind::Opening,
            source: $account,
        ));
    }

    public static function minor(?string $amount, string $currency): ?int
    {
        if ($amount === null || trim($amount) === '') {
            return null;
        }

        return Money::of(str_replace([',', ' '], '', $amount), $currency)->getMinorAmount()->toInt();
    }
}
