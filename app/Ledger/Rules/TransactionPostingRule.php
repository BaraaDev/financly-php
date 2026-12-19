<?php

namespace App\Ledger\Rules;

use App\Enums\EntryKind;
use App\Enums\TransactionKind;
use App\Ledger\Exceptions\MissingExchangeRate;
use App\Ledger\PostingLine;
use App\Ledger\PostingRequest;
use App\Models\LedgerAccount;
use App\Models\MoneyAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Money\ExchangeRates;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Turns a transaction into its journal entry (specs/004 contracts/posting-rules.md).
 * Transfers give both legs the same base amount, so they never touch income or expense (SC-003).
 */
class TransactionPostingRule
{
    public function __construct(private ExchangeRates $rates) {}

    public function requestFor(Transaction $transaction, ?User $actor = null): PostingRequest
    {
        $account = $this->ledgerAccountOf($transaction->moneyAccount);

        $lines = match ($transaction->kind) {
            TransactionKind::Income => [
                PostingLine::debit($account, $transaction->amount),
                PostingLine::credit($this->categoryAccount($transaction), $transaction->amount, $transaction->party),
            ],
            TransactionKind::Expense => [
                PostingLine::debit($this->categoryAccount($transaction), $transaction->amount, $transaction->party),
                PostingLine::credit($account, $transaction->amount),
            ],
            TransactionKind::Transfer => $this->transferLines($transaction, $account),
        };

        return new PostingRequest(
            workspace: $transaction->workspace,
            postedOn: CarbonImmutable::parse($transaction->occurred_on->toDateString()),
            description: $transaction->description,
            lines: $lines,
            actor: $actor,
            kind: EntryKind::Auto,
            source: $transaction,
        );
    }

    /**
     * @return list<PostingLine>
     */
    private function transferLines(Transaction $transaction, LedgerAccount $source): array
    {
        $destination = $this->ledgerAccountOf($transaction->toMoneyAccount);
        $sent = $transaction->amount;
        $received = $transaction->to_amount;
        $base = $transaction->workspace->base_currency;

        if ($sent->getCurrency()->getCurrencyCode() === $received->getCurrency()->getCurrencyCode()) {
            return [PostingLine::debit($destination, $received), PostingLine::credit($source, $sent)];
        }

        $baseAmount = match ($base) {
            $sent->getCurrency()->getCurrencyCode() => $sent->getAmount(),
            $received->getCurrency()->getCurrencyCode() => $received->getAmount(),
            default => $sent->getAmount()->multipliedBy(
                $this->rates->rateFor($transaction->workspace, $sent->getCurrency()->getCurrencyCode(), $base, $transaction->occurred_on)
                    ?? throw new MissingExchangeRate($sent->getCurrency()->getCurrencyCode(), $base, $transaction->occurred_on->toDateString()),
            ),
        };

        return [
            PostingLine::debit($destination, $received, rate: $this->rateGiving($baseAmount, $received)),
            PostingLine::credit($source, $sent, rate: $this->rateGiving($baseAmount, $sent)),
        ];
    }

    /**
     * The rate that turns an amount into the shared base amount.
     */
    private function rateGiving(BigDecimal $baseAmount, Money $amount): BigDecimal
    {
        return $baseAmount->dividedBy($amount->getAmount(), ExchangeRates::SCALE, RoundingMode::HalfEven);
    }

    private function ledgerAccountOf(MoneyAccount $account): LedgerAccount
    {
        return $account->ledgerAccount()->withoutGlobalScope('workspace')->sole();
    }

    private function categoryAccount(Transaction $transaction): LedgerAccount
    {
        return $transaction->category->ledgerAccount()->withoutGlobalScope('workspace')->sole();
    }
}
