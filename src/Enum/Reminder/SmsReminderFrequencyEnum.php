<?php

declare(strict_types=1);

namespace App\Enum\Reminder;

enum SmsReminderFrequencyEnum: string
{
    case ONE_TIME = 'ONE_TIME';
    case RECURRING = 'RECURRING';

    public function label(): string
    {
        return match ($this) {
            self::ONE_TIME => 'Une seule fois',
            self::RECURRING => 'Récurrent',
        };
    }
}
