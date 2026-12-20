<?php

namespace App\Service\Domain\Ledger\Contracts;

use App\Dto\Command\Domain\Ledger\CreateDebtCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;

interface CreateDebtServiceInterface
{
    public function create(
        Shop $shop,
        string $customerUuid,
        CreateDebtCommand $command,
        bool $isPureDebt = false,
    ): LedgerEntryResponse;
}
