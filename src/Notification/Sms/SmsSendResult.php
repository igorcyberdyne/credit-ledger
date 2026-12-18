<?php

declare(strict_types=1);

namespace App\Notification\Sms;

use App\Enum\Reminder\SmsMessageStatusEnum;

final readonly class SmsSendResult
{
    public function __construct(
        public bool $success,
        public ?string $providerMessageId = null,
        public ?string $errorMessage = null,
    ) {
    }

    public static function success(?string $providerMessageId = null): self
    {
        return new self(
            success: true,
            providerMessageId: $providerMessageId,
        );
    }

    public static function failure(string $errorMessage): self
    {
        return new self(
            success: false,
            errorMessage: $errorMessage,
        );
    }

    public function getStatus(): SmsMessageStatusEnum
    {
        return $this->success ? SmsMessageStatusEnum::SENT : SmsMessageStatusEnum::FAILED;
    }
}
