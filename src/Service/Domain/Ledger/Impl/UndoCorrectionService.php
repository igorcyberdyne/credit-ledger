<?php

declare(strict_types=1);

namespace App\Service\Domain\Ledger\Impl;

use App\Dto\Command\Domain\Ledger\CreateDebtCommand;
use App\Dto\Command\Domain\Ledger\CreatePaymentCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;
use App\Enum\LedgerTypeEnum;
use App\Event\Domain\LedgerCorrectionUndoneEvent;
use App\Exception\Domain\Ledger\LedgerEntryAlreadyReversedException;
use App\Exception\Domain\Ledger\LedgerEntryIsNotACorrectionException;
use App\Mapper\LedgerEntryMapper;
use App\Service\Domain\Ledger\Contracts\CreateDebtServiceInterface;
use App\Service\Domain\Ledger\Contracts\CreatePaymentServiceInterface;
use App\Service\Domain\Ledger\Contracts\GetLedgerServiceInterface;
use App\Service\Domain\Ledger\Contracts\UndoCorrectionServiceInterface;
use App\Service\Domain\Ledger\LatestLedgerEntryGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final readonly class UndoCorrectionService implements UndoCorrectionServiceInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CreateDebtServiceInterface $createDebtService,
        private CreatePaymentServiceInterface $createPaymentService,
        private GetLedgerServiceInterface $getLedgerService,
        private LedgerEntryMapper $ledgerEntryMapper,
        private EventDispatcherInterface $eventDispatcher,
        private LatestLedgerEntryGuard $latestLedgerEntryGuard,
    ) {
    }

    public function undo(
        Shop $shop,
        string $ledgerUuid,
    ): LedgerEntryResponse {
        $correctedEntry = $this->getLedgerService->getLedgerByUuidAndShop($ledgerUuid, $shop);

        if (null === $correctedEntry->getCorrectedEntry()) {
            throw new LedgerEntryIsNotACorrectionException('Cette opération n\'est pas une correction.');
        }

        if (null !== $correctedEntry->getReversal()) {
            throw new LedgerEntryAlreadyReversedException('Cette correction est déjà annulée.');
        }

        $this->latestLedgerEntryGuard->assertIsLatestActiveEntry(
            $correctedEntry,
            'Seule la dernière opération du client peut être annulée.',
        );

        return $this->entityManager->wrapInTransaction(function () use ($shop, $correctedEntry): LedgerEntryResponse {
            /**
             * 1. On annule la correction.
             */
            $reverse = $correctedEntry->reverse();
            $reverse->setShop($shop);
            $this->entityManager->persist($reverse);
            $this->entityManager->flush();

            /**
             * 2. On récupère l'opération d'origine.
             */
            $original = $correctedEntry->getCorrectedEntry();

            /**
             * 3. On recrée l'opération d'origine.
             */
            $customer = $original->getCustomer();

            // L'opération rétablie garde la date de l'opération d'origine.
            $occurredAt = ($original->getOccurredAt() ?? $original->getCreatedAt())?->format(DATE_ATOM);

            $entryResponse = match ($original->getType()) {
                LedgerTypeEnum::DEBT => $this->createDebtService->create(
                    shop: $shop,
                    customerUuid: $customer->getUuid()->toRfc4122(),
                    command: new CreateDebtCommand(
                        amountInCents: $original->getAmountInCents(),
                        description: sprintf(
                            'Rétablissement après annulation de correction (%s)',
                            $original->getAmountFormat(),
                        ),
                        occurredAt: $occurredAt,
                    ),
                ),
                LedgerTypeEnum::PAYMENT => $this->createPaymentService->create(
                    shop: $shop,
                    customerUuid: $customer->getUuid()->toRfc4122(),
                    command: new CreatePaymentCommand(
                        amountInCents: $original->getAmountInCents(),
                        paymentMethod: $original->getPaymentMethod(),
                        description: sprintf(
                            'Rétablissement après annulation de correction (%s)',
                            $original->getAmountFormat(),
                        ),
                        occurredAt: $occurredAt,
                    ),
                ),
            };

            $entry = $this->getLedgerService->getLedgerByUuid($entryResponse->uuid);

            // dispatch l'annulation d'une correction de (dette ou paiement)
            $this->eventDispatcher->dispatch(new LedgerCorrectionUndoneEvent($entry));

            return $this->ledgerEntryMapper->toResponse($entry);
        });
    }
}
