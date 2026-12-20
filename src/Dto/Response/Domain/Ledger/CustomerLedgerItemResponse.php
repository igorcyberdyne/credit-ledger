<?php

namespace App\Dto\Response\Domain\Ledger;

use App\Enum\PaymentMethodEnum;

final readonly class CustomerLedgerItemResponse
{
    public function __construct(
        public string $uuid,
        public string $type,
        public string $amount,
        public string $description,
        public string $occurredAt,
        public ?PaymentMethodEnum $paymentMethod,
        public string $status,
        public bool $isCorrection,
        public ?string $correctedEntryUuid,
        public ?string $previousAmount,
        public bool $canReverse,
        /** Ouvre la correction : la description et la date sont modifiables. */
        public bool $canCorrect,
        /** Le montant peut aussi être corrigé (faux pour une correction). */
        public bool $canCorrectAmount,
        public string $icon,
        public string $color,
        public ?string $badge,
    ) {
    }
}
