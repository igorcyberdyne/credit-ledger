<?php

namespace App\Service\Domain\Ledger\Impl;

use App\Dto\Command\Domain\Ledger\ReverseLedgerEntryCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;
use App\Event\Domain\LedgerReversedEvent;
use App\Exception\Domain\Ledger\LedgerEntryCannotBeReversedException;
use App\Mapper\LedgerEntryMapper;
use App\Service\Domain\Ledger\Contracts\GetLedgerServiceInterface;
use App\Service\Domain\Ledger\Contracts\ReverseLedgerEntryServiceInterface;
use App\Service\Domain\Ledger\LatestLedgerEntryGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class ReverseLedgerEntryService implements ReverseLedgerEntryServiceInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LedgerEntryMapper $ledgerEntryMapper,
        private GetLedgerServiceInterface $getLedgerService,
        private EventDispatcherInterface $eventDispatcher,
        private LatestLedgerEntryGuard $latestLedgerEntryGuard,
    ) {
    }

    public function reverse(
        Shop $shop,
        string $ledgerUuid,
        ReverseLedgerEntryCommand $command,
    ): LedgerEntryResponse {
        $ledgerEntry = $this->getLedgerService->getLedgerByUuidAndShop($ledgerUuid, $shop);

        if (!$ledgerEntry->canBeReversed()) {
            throw new LedgerEntryCannotBeReversedException('Cette écriture ne peut pas être annulée.');
        }

        $this->latestLedgerEntryGuard->assertIsLatestActiveEntry(
            $ledgerEntry,
            'Seule la dernière opération du client peut être annulée.',
        );

        return $this->entityManager->wrapInTransaction(
            function () use ($shop, $ledgerEntry, $command): LedgerEntryResponse {
                /**
                 * Création de l'écriture inverse.
                 */
                $reverseEntry = $ledgerEntry->reverse();
                $reverseEntry->setShop($shop);

                if (null !== $command->reason) {
                    $reverseEntry->setDescription($command->reason);
                }

                if (!empty($ledgerEntry->getDescription()) && str_contains(strtolower($ledgerEntry->getDescription()), 'annulation')) {
                    $ledgerEntry->setDescription(sprintf('Annulation: %s', $ledgerEntry->getDescription()));
                }

                /*
                 * Sauvegarde de la nouvelle écriture.
                 */
                $this->entityManager->persist($reverseEntry);

                /*
                 * Doctrine détectera automatiquement
                 * la modification du Customer.
                 */
                $this->entityManager->flush();

                // dispatch l'annulation de (dette ou paiement)
                $this->eventDispatcher->dispatch(new LedgerReversedEvent($ledgerEntry));

                return $this->ledgerEntryMapper->toResponse($reverseEntry);
            }
        );
    }
}
