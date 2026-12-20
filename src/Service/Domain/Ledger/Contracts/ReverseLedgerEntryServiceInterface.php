<?php

namespace App\Service\Domain\Ledger\Contracts;

use App\Dto\Command\Domain\Ledger\ReverseLedgerEntryCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;

interface ReverseLedgerEntryServiceInterface
{
    public function reverse(
        Shop $shop,
        string $ledgerUuid,
        ReverseLedgerEntryCommand $command,
    ): LedgerEntryResponse;
}
