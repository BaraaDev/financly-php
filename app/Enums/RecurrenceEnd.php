<?php

namespace App\Enums;

enum RecurrenceEnd: string
{
    case Never = 'never';
    case OnDate = 'on_date';
    case AfterCount = 'after_count';

    public function label(): string
    {
        return __('enums.recurrence_end.'.$this->value);
    }
}
