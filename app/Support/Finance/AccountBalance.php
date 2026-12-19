<?php

namespace App\Support\Finance;

use App\Models\MoneyAccount;
use App\Support\Money\DatedRate;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * One money account's ledger balance and its value in the base currency (specs/004 research R2).
 *
 * The balance is debits minus credits, so a card that is owed money shows a negative balance.
 */
final readonly class AccountBalance
{
    public function __construct(
        public MoneyAccount $account,
        public Money $balance,
        public Money $recordedBaseValue,
        public ?DatedRate $rate,
        public ?Money $currentBaseValue,
        public ?CarbonImmutable $lastActivityOn,
    ) {}

    public function isForeign(): bool
    {
        return $this->balance->getCurrency()->getCurrencyCode() !== $this->recordedBaseValue->getCurrency()->getCurrencyCode();
    }

    public function rateMissing(): bool
    {
        return $this->currentBaseValue === null;
    }

    /**
     * Today's value minus the value at the rates the movements were recorded with.
     */
    public function unrealizedDifference(): ?Money
    {
        if (! $this->isForeign() || $this->currentBaseValue === null) {
            return null;
        }

        return $this->currentBaseValue->minus($this->recordedBaseValue);
    }

    public function isBelowLowBalance(): bool
    {
        $threshold = $this->account->low_balance;

        return $threshold !== null && ! $this->account->kind->isLiability() && $this->balance->isLessThan($threshold);
    }

    /**
     * Cards are money owed, not money available.
     */
    public function countsAsAvailable(): bool
    {
        return ! $this->account->kind->isLiability() && ! $this->account->isArchived();
    }
}
