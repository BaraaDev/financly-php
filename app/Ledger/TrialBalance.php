<?php

namespace App\Ledger;

use App\Models\LedgerAccount;
use Brick\Money\Money;
use Carbon\CarbonInterface;

/**
 * Debit and credit totals per account in base minor units, as of a date.
 */
final readonly class TrialBalance
{
    /**
     * @param  list<array{account: LedgerAccount, debit_minor: int, credit_minor: int}>  $rows
     */
    public function __construct(
        public string $currency,
        public CarbonInterface $asOf,
        public array $rows,
    ) {}

    public function totalDebit(): Money
    {
        return Money::ofMinor(array_sum(array_column($this->rows, 'debit_minor')), $this->currency);
    }

    public function totalCredit(): Money
    {
        return Money::ofMinor(array_sum(array_column($this->rows, 'credit_minor')), $this->currency);
    }

    public function isBalanced(): bool
    {
        return $this->totalDebit()->isEqualTo($this->totalCredit());
    }

    /**
     * Signed balance of one account: positive on its normal side.
     */
    public function balanceOf(LedgerAccount $account): Money
    {
        foreach ($this->rows as $row) {
            if ($row['account']->is($account)) {
                $minor = $row['debit_minor'] - $row['credit_minor'];

                return Money::ofMinor($account->type->normalSide()->value === 'debit' ? $minor : -$minor, $this->currency);
            }
        }

        return Money::zero($this->currency);
    }
}
