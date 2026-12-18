<?php

namespace App\Notification\Sms;

class SmsMessageCommand
{
    public function __construct(
        public string $smsMessageId,
    ) {
    }
}
