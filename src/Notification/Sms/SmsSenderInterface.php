<?php

declare(strict_types=1);

namespace App\Notification\Sms;

interface SmsSenderInterface
{
    public function send(string $phoneNumber, string $content): SmsSendResult;
}
