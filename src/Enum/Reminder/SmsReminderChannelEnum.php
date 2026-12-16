<?php

namespace App\Enum\Reminder;

enum SmsReminderChannelEnum: string
{
    case SMS = 'SMS';
    case WHATSAPP = 'WHATSAPP';
}
