<?php

namespace App\Enums;

enum OccurrenceStatus: string
{
    case Waiting = 'waiting';
    case Recorded = 'recorded';
    case Skipped = 'skipped';

    public function label(): string
    {
        return __('enums.occurrence_status.'.$this->value);
    }
}
