<?php

namespace App\Enum\Reminder;

enum SmsReminderToneEnum: string
{
    case FRIENDLY = 'FRIENDLY';
    case NEUTRAL = 'NEUTRAL';
    case FIRM = 'FIRM';

    public function label(): string
    {
        return match ($this) {
            self::FRIENDLY => 'Amical',
            self::NEUTRAL => 'Neutre',
            self::FIRM => 'Ferme',
        };
    }
}
