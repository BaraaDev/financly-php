<?php

namespace App\Enums;

enum EntryKind: string
{
    case Manual = 'manual';
    case Auto = 'auto';
    case Reversal = 'reversal';
    case Opening = 'opening';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return __('enums.entry_kind.'.$this->value);
    }
}
