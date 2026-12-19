<?php

namespace App\Enums;

enum CategoryKind: string
{
    case Income = 'income';
    case Expense = 'expense';

    public function label(): string
    {
        return __('enums.category_kind.'.$this->value);
    }

    public function ledgerType(): LedgerAccountType
    {
        return match ($this) {
            self::Income => LedgerAccountType::Income,
            self::Expense => LedgerAccountType::Expense,
        };
    }
}
