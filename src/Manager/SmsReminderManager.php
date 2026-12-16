<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\Customer;
use App\Entity\SmsReminderCycle;
use App\Entity\SmsReminderRule;
use App\Enum\Reminder\SmsReminderCycleStatusEnum;
use App\Repository\LedgerEntryRepository;
use App\Repository\ShopSmsConfigurationRepository;
use App\Repository\SmsReminderCycleRepository;
use App\Repository\SmsReminderRuleRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class SmsReminderManager
{
    public function __construct(
        private LedgerEntryRepository $ledgerEntryRepository,
        private SmsReminderCycleRepository $cycleRepository,
        private SmsReminderRuleRepository $ruleRepository,
        private ShopSmsConfigurationRepository $configurationRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Analyse les dettes d'un client et crée les cycles de rappel nécessaires.
     *
     * @throws \DateMalformedStringException
     */
    public function processCustomer(
        Customer $customer,
        ?\DateTimeImmutable $now = null,
    ): void {
        $now ??= new \DateTimeImmutable();

        $balance = $this->ledgerEntryRepository->getBalance($customer);

        // Si le client n'a plus de dette, on termine tous ses cycles actifs.
        if ($balance <= 0) {
            $this->completeActiveCycles($customer, $now);
            $this->entityManager->flush();

            return;
        }

        $shop = $customer->getShop();

        if (null === $shop) {
            return;
        }

        // On vérifie que les rappels SMS sont activés pour la boutique.
        $configuration = $this->configurationRepository->findEnabledByShop($shop);

        if (null === $configuration) {
            return;
        }

        $referenceDate = $this->ledgerEntryRepository->getCurrentDebtCycleReferenceDate($customer);

        if (null === $referenceDate) {
            return;
        }

        $rules = $this->ruleRepository->findEnabledByShop($shop);

        foreach ($rules as $rule) {
            $this->createCycleIfEligible(
                customer: $customer,
                rule: $rule,
                balance: $balance,
                referenceDate: $referenceDate,
                now: $now,
            );
        }

        $this->entityManager->flush();
    }

    /**
     * @throws \DateMalformedStringException
     */
    private function createCycleIfEligible(
        Customer $customer,
        SmsReminderRule $rule,
        int $balance,
        \DateTimeImmutable $referenceDate,
        \DateTimeImmutable $now,
    ): void {
        // Un cycle actif existe déjà pour ce client et cette règle.
        $existingCycle = $this->cycleRepository->findActiveByCustomerAndRule($customer, $rule);

        if (null !== $existingCycle) {
            return;
        }

        if (!$this->isAmountEligible($rule, $balance)) {
            return;
        }

        $daysAfterCreation = $rule->getDaysAfterCreation();

        if (null === $daysAfterCreation) {
            return;
        }

        // Le premier rappel est calculé à partir du début du cycle de dette,
        // et non à partir de la date de création du cycle SMS.
        $nextSendAt = $referenceDate->modify(sprintf('+%d days', $daysAfterCreation));

        $cycle = new SmsReminderCycle();
        $cycle
            ->setCustomer($customer)
            ->setRule($rule)
            ->setReferenceDate($referenceDate)
            ->setStartedAt($now)
            ->setStatus(SmsReminderCycleStatusEnum::ACTIVE)
            ->setSentCount(0)
            ->setNextSendAt($nextSendAt);

        $this->entityManager->persist($cycle);
    }

    private function isAmountEligible(
        SmsReminderRule $rule,
        int $balance,
    ): bool {
        $minimum = $rule->getMinAmountInCents() ?? 0;
        $maximum = $rule->getMaxAmountInCents();

        if ($balance < $minimum) {
            return false;
        }

        if (null !== $maximum && $balance > $maximum) {
            return false;
        }

        return true;
    }

    private function completeActiveCycles(
        Customer $customer,
        \DateTimeImmutable $now,
    ): void {
        $activeCycles = $this->cycleRepository->findActiveByCustomer($customer);

        foreach ($activeCycles as $cycle) {
            $cycle
                ->setStatus(SmsReminderCycleStatusEnum::COMPLETED)
                ->setCompletedAt($now)
                ->setNextSendAt(null);
        }
    }
}
