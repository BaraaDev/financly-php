<?php

namespace App\Ledger\Rules;

use App\Enums\DebtOrigin;
use App\Enums\EntryKind;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\PostingLine;
use App\Ledger\PostingRequest;
use App\Models\Debt;
use App\Models\DebtPayment;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Party;
use App\Models\User;
use App\Support\Money\ExchangeRates;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Turns debts and their payments into journal entries (specs/007 contracts/posting-rules.md).
 * Principal sits on receivables or payables tagged with the party; interest is income or expense when paid.
 * Lines come in debit/credit pairs of equal base amount, so rounding never unbalances an entry.
 */
class DebtPostingRule
{
    public function __construct(private ExchangeRates $rates) {}

    /**
     * Owed to me: receivables against the account (or opening balances). I owe: the reverse, against payables.
     */
    public function opening(Debt $debt, ?User $actor = null): PostingRequest
    {
        $debtSide = $this->debtAccount($debt);
        $existing = $debt->origin === DebtOrigin::ExistingBalance;

        $other = $existing ? $this->system($debt, 'opening_equity') : $this->ledgerAccountOf($this->moneyAccount($debt));
        $otherAmount = $existing ? $debt->principal : $this->accountAmount($this->moneyAccount($debt), $debt->principal, $debt->account_amount_minor);

        $lines = $debt->direction->isOwedToMe()
            ? $this->pair($debt, $debtSide, $debt->principal, $this->party($debt), $other, $otherAmount, null)
            : $this->pair($debt, $other, $otherAmount, null, $debtSide, $debt->principal, $this->party($debt));

        return new PostingRequest(
            workspace: $debt->workspace,
            postedOn: $debt->started_on,
            description: __('debts.entries.opening', ['title' => $debt->title, 'party' => $this->party($debt)->name]),
            lines: $lines,
            actor: $actor,
            kind: $existing ? EntryKind::Opening : EntryKind::Auto,
            source: $debt,
        );
    }

    /**
     * Money received or paid: principal clears receivables or payables, interest is income or expense.
     */
    public function payment(DebtPayment $payment, int $principalMinor, int $interestMinor, ?User $actor = null): PostingRequest
    {
        $debt = $payment->debt;
        $account = $this->ledgerAccountOf($payment->moneyAccount);
        $principal = Money::ofMinor($principalMinor, $debt->currency);
        $interest = Money::ofMinor($interestMinor, $debt->currency);
        [$accountPrincipal, $accountInterest] = $this->splitAccountAmount($payment, $principal, $interest);
        $owedToMe = $debt->direction->isOwedToMe();
        $lines = [];

        if ($principal->isPositive()) {
            $lines = $owedToMe
                ? $this->pair($debt, $account, $accountPrincipal, null, $this->debtAccount($debt), $principal, $this->party($debt), $payment->paid_on)
                : $this->pair($debt, $this->debtAccount($debt), $principal, $this->party($debt), $account, $accountPrincipal, null, $payment->paid_on);
        }

        if ($interest->isPositive()) {
            $lines = [...$lines, ...($owedToMe
                ? $this->pair($debt, $account, $accountInterest, null, $this->system($debt, 'interest_income'), $interest, $this->party($debt), $payment->paid_on)
                : $this->pair($debt, $this->system($debt, 'interest_expense'), $interest, $this->party($debt), $account, $accountInterest, null, $payment->paid_on))];
        }

        return $this->request($payment, __('debts.entries.payment', ['title' => $debt->title, 'party' => $this->party($debt)->name]), $lines, $actor);
    }

    /**
     * Forgiven or written-off principal: a bad debt when it was owed to me, other income when I owed it.
     */
    public function forgiveness(DebtPayment $payment, ?User $actor = null): PostingRequest
    {
        $debt = $payment->debt;
        $amount = $payment->amount;

        $lines = $debt->direction->isOwedToMe()
            ? [PostingLine::debit($this->system($debt, 'bad_debts'), $amount, $this->party($debt)), PostingLine::credit($this->debtAccount($debt), $amount, $this->party($debt))]
            : [PostingLine::debit($this->debtAccount($debt), $amount, $this->party($debt)), PostingLine::credit($this->system($debt, 'other_income'), $amount, $this->party($debt))];

        return $this->request($payment, __('debts.entries.'.$payment->kind->value, ['title' => $debt->title, 'party' => $this->party($debt)->name]), $lines, $actor);
    }

    /**
     * @param  list<PostingLine>  $lines
     */
    private function request(DebtPayment $payment, string $description, array $lines, ?User $actor): PostingRequest
    {
        return new PostingRequest(
            workspace: $payment->debt->workspace,
            postedOn: $payment->paid_on,
            description: $description,
            lines: $lines,
            actor: $actor,
            kind: EntryKind::Auto,
            source: $payment,
        );
    }

    /**
     * A debit and a credit with the same base amount. Amounts in two currencies get rates that keep both entered amounts.
     *
     * @return list<PostingLine>
     */
    private function pair(Debt $debt, LedgerAccount $debit, Money $debitAmount, ?Party $debitParty, LedgerAccount $credit, Money $creditAmount, ?Party $creditParty, ?CarbonImmutable $on = null): array
    {
        $on ??= $debt->started_on;
        $debitCurrency = $debitAmount->getCurrency()->getCurrencyCode();
        $creditCurrency = $creditAmount->getCurrency()->getCurrencyCode();
        $base = $debt->workspace->base_currency;

        if ($debitCurrency === $creditCurrency) {
            $rate = $debitCurrency === $base ? null : $this->rateOn($debt, $debitCurrency, $on);

            return [
                PostingLine::debit($debit, $debitAmount, $debitParty, rate: $rate),
                PostingLine::credit($credit, $creditAmount, $creditParty, rate: $rate),
            ];
        }

        $baseAmount = match ($base) {
            $debitCurrency => $debitAmount->getAmount(),
            $creditCurrency => $creditAmount->getAmount(),
            default => $debitAmount->getAmount()->multipliedBy($this->rateOn($debt, $debitCurrency, $on)),
        };

        return [
            PostingLine::debit($debit, $debitAmount, $debitParty, rate: $this->rateGiving($baseAmount, $debitAmount)),
            PostingLine::credit($credit, $creditAmount, $creditParty, rate: $this->rateGiving($baseAmount, $creditAmount)),
        ];
    }

    /**
     * @return array{0: Money, 1: Money}
     */
    private function splitAccountAmount(DebtPayment $payment, Money $principal, Money $interest): array
    {
        $accountCurrency = $payment->moneyAccount->currency;

        if ($accountCurrency === $payment->currency || $payment->account_amount_minor === null) {
            return [$principal, $interest];
        }

        $total = Money::ofMinor($payment->account_amount_minor, $accountCurrency);

        if ($interest->isZero()) {
            return [$total, Money::zero($accountCurrency)];
        }

        if ($principal->isZero()) {
            return [Money::zero($accountCurrency), $total];
        }

        [$first, $second] = $total->allocate([$principal->getMinorAmount()->toInt(), $interest->getMinorAmount()->toInt()], AllocationMode::FloorToFirst);

        return [$first, $second];
    }

    private function accountAmount(MoneyAccount $account, Money $debtAmount, ?int $accountAmountMinor): Money
    {
        return $account->currency === $debtAmount->getCurrency()->getCurrencyCode() || $accountAmountMinor === null
            ? $debtAmount
            : Money::ofMinor($accountAmountMinor, $account->currency);
    }

    private function rateOn(Debt $debt, string $currency, CarbonImmutable $on): BigDecimal
    {
        $base = $debt->workspace->base_currency;

        return $this->rates->rateFor($debt->workspace, $currency, $base, $on)
            ?? throw new MissingExchangeRate($currency, $base, $on->toDateString());
    }

    private function rateGiving(BigDecimal $baseAmount, Money $amount): BigDecimal
    {
        return $baseAmount->dividedBy($amount->getAmount(), ExchangeRates::SCALE, RoundingMode::HalfEven);
    }

    private function debtAccount(Debt $debt): LedgerAccount
    {
        return $this->system($debt, $debt->direction->isOwedToMe() ? 'receivables' : 'payables');
    }

    private function moneyAccount(Debt $debt): MoneyAccount
    {
        return $debt->moneyAccount()->withoutGlobalScope('workspace')->sole();
    }

    private function party(Debt $debt): Party
    {
        return $debt->relationLoaded('party') && $debt->party !== null
            ? $debt->party
            : $debt->setRelation('party', $debt->party()->withoutGlobalScope('workspace')->sole())->party;
    }

    private function system(Debt $debt, string $key): LedgerAccount
    {
        return LedgerAccount::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $debt->workspace_id)
            ->where('system_key', $key)
            ->sole();
    }

    private function ledgerAccountOf(MoneyAccount $account): LedgerAccount
    {
        return $account->ledgerAccount()->withoutGlobalScope('workspace')->sole();
    }
}
