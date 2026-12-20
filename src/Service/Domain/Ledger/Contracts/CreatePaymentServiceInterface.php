<?php

namespace App\Service\Domain\Ledger\Contracts;

use App\Dto\Command\Domain\Ledger\CreatePaymentCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;

interface CreatePaymentServiceInterface
{
    public function create(
        Shop $shop,
        string $customerUuid,
        CreatePaymentCommand $command,
        bool $isPurePayment = false,
    ): LedgerEntryResponse;
}
