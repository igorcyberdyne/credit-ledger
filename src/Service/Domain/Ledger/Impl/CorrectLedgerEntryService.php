<?php

namespace App\Service\Domain\Ledger\Impl;

use App\Dto\Command\Domain\Ledger\CorrectLedgerEntryCommand;
use App\Dto\Command\Domain\Ledger\CreateDebtCommand;
use App\Dto\Command\Domain\Ledger\CreatePaymentCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\LedgerEntry;
use App\Entity\Shop;
use App\Enum\LedgerTypeEnum;
use App\Event\Domain\LedgerCorrectedEvent;
use App\Exception\Domain\Ledger\LedgerEntryCannotBeCorrectedException;
use App\Mapper\LedgerEntryMapper;
use App\Service\Domain\Ledger\Contracts\CorrectLedgerEntryServiceInterface;
use App\Service\Domain\Ledger\Contracts\CreateDebtServiceInterface;
use App\Service\Domain\Ledger\Contracts\CreatePaymentServiceInterface;
use App\Service\Domain\Ledger\Contracts\GetLedgerServiceInterface;
use App\Service\Domain\Ledger\LatestLedgerEntryGuard;
use App\Tools\DateFormatter;
use App\ValueObject\Money;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final readonly class CorrectLedgerEntryService implements CorrectLedgerEntryServiceInterface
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

    /**
     * Corrige une écriture en créant son inverse puis une nouvelle écriture.
     */
    public function correct(
        Shop $shop,
        string $ledgerUuid,
        CorrectLedgerEntryCommand $command,
    ): LedgerEntryResponse {
        $ledgerEntry = $this->getLedgerService->getLedgerByUuidAndShop($ledgerUuid, $shop);

        if ($ledgerEntry->isCancelled()) {
            throw new LedgerEntryCannotBeCorrectedException('Cette écriture est annulée et ne peut plus être corrigée.');
        }

        // S'applique aussi à la seule modification de la description ou de la date.
        $this->latestLedgerEntryGuard->assertIsLatestActiveEntry(
            $ledgerEntry,
            'Seule la dernière opération du client peut être corrigée.',
        );

        $amountChanged = $ledgerEntry->getAmountInCents() != $command->amountInCents;

        // Le montant d'une correction ne se corrige pas : on annule la correction
        // (retour à l'écriture d'origine), puis on corrige celle-ci.
        // La description et la date d'une correction restent modifiables.
        if ($amountChanged && !$ledgerEntry->canCorrect()) {
            throw new LedgerEntryCannotBeCorrectedException('Le montant de cette correction ne peut pas être modifié. Annulez la correction pour revenir à l\'écriture d\'origine, puis corrigez celle-ci.');
        }

        if ($command->description != $ledgerEntry->getDescription()) {
            $ledgerEntry->setDescription($command->description);
        }

        $fromMobile = DateFormatter::fromApi($command->occurredAt);
        if (null !== $fromMobile) {
            $ledgerEntry->setOccurredAt($fromMobile);
        }

        // Update description or occurredAt
        if (!$amountChanged) {
            $this->entityManager->flush();

            return $this->ledgerEntryMapper->toResponse($ledgerEntry);
        }

        return $this->entityManager->wrapInTransaction(
            function () use (
                $shop,
                $ledgerEntry,
                $command,
            ): LedgerEntryResponse {
                /**
                 * 1. On annule la correction.
                 */
                $reverse = $ledgerEntry->reverse();
                $reverse->setShop($shop);
                $this->entityManager->persist($reverse);

                /**
                 * 2. Création de la nouvelle écriture.
                 *
                 * Elle reprend la date de l'écriture corrigée (éventuellement
                 * modifiée ci-dessus par la date envoyée par le mobile) :
                 * corriger un montant ne doit pas rajeunir l'opération.
                 */
                $customer = $ledgerEntry->getCustomer();
                $occurredAt = $this->formatOccurredAt($ledgerEntry);
                $entryResponse = match ($ledgerEntry->getType()) {
                    LedgerTypeEnum::DEBT => $this->createDebtService->create(
                        shop: $shop,
                        customerUuid: $customer->getUuid()->toRfc4122(),
                        command: new CreateDebtCommand(
                            amountInCents: $command->amountInCents,
                            description: $this->formatDescription(
                                $command,
                                $ledgerEntry
                            ),
                            occurredAt: $occurredAt,
                        ),
                    ),
                    LedgerTypeEnum::PAYMENT => $this->createPaymentService->create(
                        shop: $shop,
                        customerUuid: $customer->getUuid()->toRfc4122(),
                        command: new CreatePaymentCommand(
                            amountInCents: $command->amountInCents,
                            paymentMethod: $command->paymentMethod,
                            description: $this->formatDescription(
                                $command,
                                $ledgerEntry
                            ),
                            occurredAt: $occurredAt,
                        ),
                    ),
                };

                $entry = $this->getLedgerService->getLedgerByUuid($entryResponse->uuid);
                $entry->setCorrectedEntry($ledgerEntry);
                $ledgerEntry->addCorrection($entry);

                $this->entityManager->flush();

                $this->eventDispatcher->dispatch(new LedgerCorrectedEvent($ledgerEntry));

                return $this->ledgerEntryMapper->toResponse($entry);
            }
        );
    }

    private function formatOccurredAt(LedgerEntry $ledgerEntry): ?string
    {
        return ($ledgerEntry->getOccurredAt() ?? $ledgerEntry->getCreatedAt())?->format(DATE_ATOM);
    }

    private function formatDescription(
        CorrectLedgerEntryCommand $command,
        LedgerEntry $ledgerEntry,
    ): string {
        return $command->description ?? sprintf(
            'Correction%s : %s -> %s',
            !empty($ledgerEntry->getDescription()) ? "({$ledgerEntry->getDescription()})" : '',
            $ledgerEntry->getAmountFormat(),
            (new Money($command->amountInCents, $ledgerEntry->getShop()->getCurrency()))->format(),
        );
    }
}
