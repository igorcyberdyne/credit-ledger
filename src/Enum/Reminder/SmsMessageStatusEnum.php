<?php

declare(strict_types=1);

namespace App\Enum\Reminder;

enum SmsMessageStatusEnum: string
{
    case PENDING = 'PENDING';
    case PROCESSING = 'PROCESSING';
    case SENT = 'SENT';
    case FAILED = 'FAILED';
    case CANCELLED = 'CANCELLED';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'En attente',
            self::PROCESSING => 'En cours',
            self::SENT => 'Envoyé',
            self::FAILED => 'Échec',
            self::CANCELLED => 'Annulé',
        };
    }
}
