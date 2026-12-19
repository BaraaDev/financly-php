<?php

namespace App\Enums;

enum MoneyAccountKind: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case EWallet = 'ewallet';
    case Card = 'card';
    case Savings = 'savings';

    public function label(): string
    {
        return __('enums.money_account_kind.'.$this->value);
    }

    /**
     * SVG path of the account icon (artboard 28).
     */
    public function icon(): string
    {
        return match ($this) {
            self::Cash => 'M3 7h18v10H3zM12 10a2 2 0 1 0 0 4a2 2 0 1 0 0-4zM6 12h.01M18 12h.01',
            self::Bank, self::Savings => 'M3 10l9-6 9 6M5 10v8M9.5 10v8M14.5 10v8M19 10v8M3 20h18',
            self::EWallet => 'M8 3h8a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H8a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zM11 18h2',
            self::Card => 'M3 6h18v12H3zM3 10h18M7 15h4',
        };
    }

    /**
     * The system key of the ledger group that holds accounts of this kind (research R1).
     */
    public function groupKey(): string
    {
        return match ($this) {
            self::Cash => 'cash',
            self::Bank => 'bank',
            self::EWallet => 'e_wallets',
            self::Savings => 'savings',
            self::Card => 'credit_cards',
        };
    }

    /**
     * Cards hold money owed, so they live on the liability side of the ledger.
     */
    public function isLiability(): bool
    {
        return $this === self::Card;
    }

    /**
     * The section of the accounts screen: banks, wallets and cash, or cards.
     */
    public function displayGroup(): string
    {
        return match ($this) {
            self::Bank, self::Savings => 'banks',
            self::EWallet, self::Cash => 'wallets_cash',
            self::Card => 'cards',
        };
    }
}
