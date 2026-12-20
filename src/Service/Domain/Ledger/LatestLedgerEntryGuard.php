<?php

declare(strict_types=1);

namespace App\Service\Domain\Ledger;

use App\Entity\LedgerEntry;
use App\Exception\Domain\Ledger\LedgerEntryNotLatestException;
use App\Repository\LedgerEntryRepository;

/**
 * Règle métier : seule la dernière écriture active d'un client
 * (ni annulée, ni écriture d'annulation) peut être annulée ou corrigée.
 *
 * C'est la même écriture que celle que la timeline rend modifiable
 * (LedgerEntryRepository::findLatestActiveEntry()).
 */
final readonly class LatestLedgerEntryGuard
{
    public function __construct(
        private LedgerEntryRepository $ledgerEntryRepository,
    ) {
    }

    /**
     * @throws LedgerEntryNotLatestException
     */
    public function assertIsLatestActiveEntry(LedgerEntry $entry, string $message): void
    {
        $latest = $this->ledgerEntryRepository->findLatestActiveEntry($entry->getCustomer());

        if (null === $latest || !$latest->getUuid()->equals($entry->getUuid())) {
            throw new LedgerEntryNotLatestException($message);
        }
    }
}
