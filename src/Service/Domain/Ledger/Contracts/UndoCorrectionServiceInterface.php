<?php

namespace App\Service\Domain\Ledger\Contracts;

use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;

interface UndoCorrectionServiceInterface
{
    public function undo(
        Shop $shop,
        string $ledgerUuid,
    ): LedgerEntryResponse;
}
