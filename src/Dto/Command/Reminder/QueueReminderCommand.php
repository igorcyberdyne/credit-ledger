<?php

namespace App\Dto\Command\Reminder;

use App\Enum\Reminder\SmsReminderChannelEnum;
use App\Enum\Reminder\SmsReminderToneEnum;

class QueueReminderCommand
{
    public function __construct(
        public SmsReminderChannelEnum $channel,
        public SmsReminderToneEnum $tone,
    ) {
    }
}
