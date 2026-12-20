<?php

namespace App\Service\Domain\Ledger\Contracts;

use App\Dto\Command\Domain\Ledger\CorrectLedgerEntryCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;

interface CorrectLedgerEntryServiceInterface
{
    /**
     * Corrige une écriture en créant son inverse puis une nouvelle écriture.
     */
    public function correct(
        Shop $shop,
        string $ledgerUuid,
        CorrectLedgerEntryCommand $command,
    ): LedgerEntryResponse;
}
