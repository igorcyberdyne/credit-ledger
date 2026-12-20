<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\ShopSmsConfiguration;
use App\Entity\SmsReminderCycle;
use App\Repository\LedgerEntryRepository;
use App\Repository\ShopSmsConfigurationRepository;
use App\Repository\SmsReminderCycleRepository;

final readonly class SmsReminderProcessor
{
    public function __construct(
        private SmsReminderCycleRepository $cycleRepository,
        private LedgerEntryRepository $ledgerEntryRepository,
        private ShopSmsConfigurationRepository $configurationRepository,
        private SmsReminderManager $reminderManager,
    ) {
    }

    /**
     * Récupère les cycles échus et retourne ceux qui sont éligibles
     * à la génération d'un SMS.
     *
     * @return list<SmsReminderCycle>
     */
    public function processDueCycles(
        ?\DateTimeImmutable $now = null,
        int $limit = 100,
    ): array {
        $now ??= new \DateTimeImmutable();

        if ($limit < 1) {
            throw new \InvalidArgumentException('The limit must be greater than zero.');
        }

        $dueCycles = $this->cycleRepository->findDueCycles($now, $limit);

        $eligibleCycles = [];
        $processedCustomers = [];
        $configurations = [];

        foreach ($dueCycles as $cycle) {
            $customer = $cycle->getCustomer();
            $rule = $cycle->getRule();

            if (null === $customer || null === $rule) {
                continue;
            }

            $customerKey = spl_object_id($customer);

            // Un client peut avoir plusieurs cycles actifs.
            // On vérifie son solde une seule fois par exécution.
            $balance = $this->ledgerEntryRepository->getBalance($customer);

            if ($balance <= 0) {
                if (!isset($processedCustomers[$customerKey])) {
                    $this->reminderManager->completeCustomerCycles(
                        $customer,
                        $now
                    );

                    $processedCustomers[$customerKey] = true;
                }

                continue;
            }

            $phoneNumber = trim((string) $customer->getPhone());

            if ('' === $phoneNumber) {
                continue;
            }

            $shop = $customer->getShop();

            if (null === $shop) {
                continue;
            }

            $shopKey = spl_object_id($shop);

            // Évite de récupérer plusieurs fois la configuration
            // pour une même boutique.
            if (!array_key_exists($shopKey, $configurations)) {
                $configurations[$shopKey] =
                    $this->configurationRepository->findEnabledByShop($shop);
            }

            $configuration = $configurations[$shopKey];

            if (
                !$configuration instanceof ShopSmsConfiguration
                || !$configuration->isEnabled()
            ) {
                continue;
            }

            if (!$this->isWithinSendingWindow($configuration, $now)) {
                continue;
            }

            $eligibleCycles[] = $cycle;
        }

        return $eligibleCycles;
    }

    private function isWithinSendingWindow(
        ShopSmsConfiguration $configuration,
        \DateTimeImmutable $now,
    ): bool {
        $startTime = $configuration->getSendingStartTime();
        $endTime = $configuration->getSendingEndTime();

        if (null === $startTime || null === $endTime) {
            return false;
        }

        $currentTime = $now->format('H:i');

        // Plage horaire classique : 08:00 - 20:00.
        if ($startTime <= $endTime) {
            return $currentTime >= $startTime
                && $currentTime <= $endTime;
        }

        // Plage traversant minuit : 22:00 - 06:00.
        return $currentTime >= $startTime
            || $currentTime <= $endTime;
    }
}
