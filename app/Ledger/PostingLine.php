<?php

namespace App\Ledger;

use App\Enums\Side;
use App\Models\LedgerAccount;
use App\Models\Party;
use Brick\Math\BigDecimal;
use Brick\Money\Money;

/**
 * One debit or credit of a posting request, in its own currency.
 *
 * A rate, when given, replaces the day's rate lookup; transfers use it to keep both entered amounts (specs/004 research R3).
 */
final readonly class PostingLine
{
    public function __construct(
        public LedgerAccount $account,
        public Side $side,
        public Money $amount,
        public ?Party $party = null,
        public ?string $memo = null,
        public ?BigDecimal $rate = null,
    ) {}

    public static function debit(LedgerAccount $account, Money $amount, ?Party $party = null, ?string $memo = null, ?BigDecimal $rate = null): self
    {
        return new self($account, Side::Debit, $amount, $party, $memo, $rate);
    }

    public static function credit(LedgerAccount $account, Money $amount, ?Party $party = null, ?string $memo = null, ?BigDecimal $rate = null): self
    {
        return new self($account, Side::Credit, $amount, $party, $memo, $rate);
    }
}
