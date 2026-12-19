<?php

namespace App\Enums;

enum FollowUpChannel: string
{
    case Call = 'call';
    case Message = 'message';
    case Visit = 'visit';
    case Reminder = 'reminder';

    public function label(): string
    {
        return __('enums.follow_up_channel.'.$this->value);
    }
}
