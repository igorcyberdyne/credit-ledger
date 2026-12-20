<?php

declare(strict_types=1);

namespace App\Service\Domain\Ledger;

use App\Dto\Response\Domain\Ledger\CustomerLedgerItemResponse;
use App\Entity\LedgerEntry;
use App\Enum\LedgerTypeEnum;
use App\Tools\DateFormatter;

final class CustomerLedgerTimelineBuilder
{
    /**
     * Construit la timeline métier affichée dans l'application.
     *
     * Les écritures techniques d'annulation ne sont jamais exposées. La requête
     * de l'historique les exclut déjà ; le filtre ci-dessous protège les autres appelants.
     *
     * @param iterable<LedgerEntry> $entries
     * @param string|null           $editableEntryUuid UUID de la seule écriture modifiable :
     *                                                 la dernière écriture active du client
     *                                                 (LedgerEntryRepository::findLatestActiveEntry),
     *                                                 calculée hors pagination
     *
     * @return CustomerLedgerItemResponse[]
     */
    public function build(iterable $entries, ?string $editableEntryUuid = null): array
    {
        $timeline = [];

        foreach ($entries as $entry) {
            if ($entry->isReverseEntry()) {
                continue;
            }

            $timeline[] = $this->buildItem($entry, $editableEntryUuid);
        }

        return $timeline;
    }

    private function buildItem(LedgerEntry $entry, ?string $editableEntryUuid): CustomerLedgerItemResponse
    {
        $uuid = $entry->getUuid()->toRfc4122();
        $isEditable = $uuid === $editableEntryUuid;

        return new CustomerLedgerItemResponse(
            uuid: $uuid,
            type: $entry->getType()->value,
            amount: $entry->getAmountDecimal(),
            description: $this->buildDescription($entry),
            occurredAt: DateFormatter::toApi($entry->getOccurredAt() ?? $entry->getCreatedAt()),
            paymentMethod: $entry->getPaymentMethod(),
            status: $entry->isCancelled() ? 'CANCELLED' : 'ACTIVE',
            isCorrection: $entry->isCorrection(),
            correctedEntryUuid: $entry->getCorrectedEntry()?->getUuid()->toRfc4122(),
            previousAmount: $entry->getCorrectedEntry()?->getAmountDecimal(),
            // Sur une correction, l'annulation rétablit l'écriture d'origine.
            canReverse: $isEditable && $entry->canBeReversed(),
            // Une correction garde sa description et sa date modifiables...
            canCorrect: $isEditable && !$entry->isCancelled(),
            // ... mais pas son montant (voir CorrectLedgerEntryService).
            canCorrectAmount: $isEditable && $entry->canCorrect(),
            icon: $this->buildIcon($entry),
            color: $this->buildColor($entry),
            badge: $this->buildBadge($entry),
        );
    }

    /**
     * Libellé affiché dans l'application.
     *
     * L'état « annulé » est vérifié avant l'état « correction » :
     * une correction annulée doit apparaître comme annulée.
     */
    private function buildDescription(LedgerEntry $entry): string
    {
        $isDebt = LedgerTypeEnum::DEBT === $entry->getType();

        if ($entry->isCancelled()) {
            if ($entry->isCorrection()) {
                return $this->withDescription(
                    sprintf('Correction annulée (%s)', $this->correctionAmounts($entry)),
                    $this->userDescription($entry),
                );
            }

            if ($this->isReplacedByCorrection($entry)) {
                return $this->withDescription(
                    $isDebt ? 'Dette remplacée par une correction' : 'Paiement remplacé par une correction',
                    $entry->getDescription(),
                );
            }

            return $this->withDescription(
                $isDebt ? 'Dette annulée' : 'Paiement annulé',
                $entry->getDescription(),
            );
        }

        if ($entry->isCorrection()) {
            return $this->withDescription(
                sprintf('%s (%s)', $isDebt ? 'Dette corrigée' : 'Paiement corrigé', $this->correctionAmounts($entry)),
                $this->userDescription($entry),
            );
        }

        return $entry->getDescription() ?? ($isDebt ? 'Dette' : 'Paiement');
    }

    private function buildIcon(LedgerEntry $entry): string
    {
        if ($entry->isCancelled()) {
            return $this->isReplacedByCorrection($entry) ? 'edit' : 'undo';
        }

        if ($entry->isCorrection()) {
            return 'edit';
        }

        return match ($entry->getType()) {
            LedgerTypeEnum::DEBT => 'arrow_up',
            LedgerTypeEnum::PAYMENT => 'arrow_down',
        };
    }

    private function buildColor(LedgerEntry $entry): string
    {
        if ($entry->isCancelled()) {
            return 'grey';
        }

        return match ($entry->getType()) {
            LedgerTypeEnum::DEBT => 'red',
            LedgerTypeEnum::PAYMENT => 'green',
        };
    }

    private function buildBadge(LedgerEntry $entry): ?string
    {
        if ($entry->isCancelled()) {
            return $this->isReplacedByCorrection($entry) ? 'Corrigée' : 'Annulée';
        }

        if ($entry->isCorrection()) {
            return 'Correction';
        }

        return null;
    }

    /**
     * Écriture d'origine annulée par une correction de montant
     * (et non par une annulation simple).
     */
    private function isReplacedByCorrection(LedgerEntry $entry): bool
    {
        return !$entry->isCorrection() && !$entry->getCorrections()->isEmpty();
    }

    /**
     * « 10,00 € → 15,00 € ».
     */
    private function correctionAmounts(LedgerEntry $correction): string
    {
        return sprintf(
            '%s → %s',
            $correction->getCorrectedEntry()?->getAmountFormat(),
            $correction->getAmountFormat(),
        );
    }

    /**
     * Description d'une correction saisie par l'utilisateur.
     *
     * Sans description envoyée, CorrectLedgerEntryService::formatDescription()
     * en génère une (« Correction… : 10,00 € -> 15,00 € ») : elle répète les
     * montants déjà affichés dans le libellé, on ne la reprend donc pas.
     */
    private function userDescription(LedgerEntry $correction): ?string
    {
        $description = $correction->getDescription();

        if (null === $description || (str_starts_with($description, 'Correction') && str_contains($description, ' -> '))) {
            return null;
        }

        return $description;
    }

    private function withDescription(string $label, ?string $description): string
    {
        $description = null !== $description ? trim($description) : '';

        return '' === $description ? $label : sprintf('%s : %s', $label, $description);
    }
}
