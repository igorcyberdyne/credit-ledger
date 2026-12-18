<?php

namespace App\Dto\Response\Reminder;

class ReminderResponse
{
    public function __construct(
        public string $uuid,
        public string $status,
    ) {
    }
}
