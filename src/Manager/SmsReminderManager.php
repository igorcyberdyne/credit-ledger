<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\Customer;
use App\Entity\SmsReminderCycle;
use App\Entity\SmsReminderRule;
use App\Enum\Reminder\SmsReminderCycleStatusEnum;
use App\Enum\Reminder\SmsReminderFrequencyEnum;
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
    public function processCustomer(Customer $customer, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable();

        $balance = $this->ledgerEntryRepository->getBalance($customer);

        // Si le client n'a plus de dette, on termine tous ses cycles actifs.
        if ($balance <= 0) {
            $this->completeCustomerCycles($customer, $now);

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

        $referenceDate = $this->ledgerEntryRepository->getOldestUnpaidDebtDate($customer);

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

    public function completeCustomerCycles(
        Customer $customer,
        \DateTimeImmutable $now,
    ): void {
        $this->completeActiveCycles($customer, $now);
        $this->entityManager->flush();
    }

    /**
     * @throws \DateMalformedStringException
     */
    public function onReminderSent(
        SmsReminderCycle $cycle,
        \DateTimeImmutable $sentAt,
    ): void {
        $sentCount = ($cycle->getSentCount() ?? 0) + 1;

        $cycle->setSentCount($sentCount)->setLastSentAt($sentAt);

        $customer = $cycle->getCustomer();
        $rule = $cycle->getRule();

        if (null === $customer || null === $rule) {
            return;
        }

        // Le client a peut-être réglé sa dette entre la mise en file
        // du SMS et son envoi effectif.
        if ($this->ledgerEntryRepository->getBalance($customer) <= 0) {
            $this->completeCycle($cycle, $sentAt);

            return;
        }

        // Une règle ONE_TIME ne génère qu'un seul rappel.
        if (SmsReminderFrequencyEnum::ONE_TIME === $rule->getFrequency()) {
            $this->completeCycle($cycle, $sentAt);

            return;
        }

        // La limite d'occurrences est atteinte.
        $maxOccurrences = $rule->getMaxOccurrences();

        if (null !== $maxOccurrences && $sentCount >= $maxOccurrences) {
            $this->completeCycle($cycle, $sentAt);

            return;
        }

        $frequencyDays = $rule->getFrequencyDays();

        // Une règle récurrente doit obligatoirement avoir un intervalle.
        if (null === $frequencyDays || $frequencyDays <= 0) {
            $this->completeCycle($cycle, $sentAt);

            return;
        }

        $cycle->setNextSendAt($sentAt->modify(sprintf('+%d days', $frequencyDays)));
    }

    private function completeCycle(
        SmsReminderCycle $cycle,
        \DateTimeImmutable $completedAt,
    ): void {
        $cycle
            ->setStatus(SmsReminderCycleStatusEnum::COMPLETED)
            ->setCompletedAt($completedAt)
            ->setNextSendAt(null);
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

        $daysAfterReferenceDate = $rule->getDaysAfterReferenceDate();

        // Le premier rappel est calculé à partir du début du cycle de dette,
        // et non à partir de la date de création du cycle SMS.
        $nextSendAt = $referenceDate->modify(sprintf('+%d days', $daysAfterReferenceDate));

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

    private function isAmountEligible(SmsReminderRule $rule, int $balance): bool
    {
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

    private function completeActiveCycles(Customer $customer, \DateTimeImmutable $now): void
    {
        $activeCycles = $this->cycleRepository->findActiveByCustomer($customer);

        foreach ($activeCycles as $cycle) {
            $cycle
                ->setStatus(SmsReminderCycleStatusEnum::COMPLETED)
                ->setCompletedAt($now)
                ->setNextSendAt(null);
        }
    }
}
