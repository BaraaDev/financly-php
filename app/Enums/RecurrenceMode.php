<?php

namespace App\Enums;

enum RecurrenceMode: string
{
    case Automatic = 'automatic';
    case Confirm = 'confirm';

    public function label(): string
    {
        return __('enums.recurrence_mode.'.$this->value);
    }
}
