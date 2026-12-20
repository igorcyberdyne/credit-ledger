<?php

declare(strict_types=1);

namespace App\Tests\Manager;

use App\Entity\Customer;
use App\Entity\Shop;
use App\Entity\ShopSmsConfiguration;
use App\Entity\SmsReminderCycle;
use App\Entity\SmsReminderRule;
use App\Manager\SmsReminderManager;
use App\Manager\SmsReminderProcessor;
use App\Repository\LedgerEntryRepository;
use App\Repository\ShopSmsConfigurationRepository;
use App\Repository\SmsReminderCycleRepository;
use App\Repository\SmsReminderRuleRepository;
use App\Tests\Tools\BasicTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class SmsReminderProcessorTest extends BasicTestCase
{
    private SmsReminderCycleRepository $cycleRepository;
    private LedgerEntryRepository $ledgerEntryRepository;
    private ShopSmsConfigurationRepository $configurationRepository;
    private EntityManagerInterface $entityManager;

    private SmsReminderProcessor $processor;

    protected function setUp(): void
    {
        $this->cycleRepository = $this->createMock(
            SmsReminderCycleRepository::class
        );

        $this->ledgerEntryRepository = $this->createMock(
            LedgerEntryRepository::class
        );

        $this->configurationRepository = $this->createMock(
            ShopSmsConfigurationRepository::class
        );

        $this->entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $reminderManager = new SmsReminderManager(
            $this->ledgerEntryRepository,
            $this->cycleRepository,
            $this->createMock(SmsReminderRuleRepository::class),
            $this->configurationRepository,
            $this->entityManager,
        );

        $this->processor = new SmsReminderProcessor(
            $this->cycleRepository,
            $this->ledgerEntryRepository,
            $this->configurationRepository,
            $reminderManager,
        );
    }

    public function testItReturnsEligibleDueCycle(): void
    {
        $now = new \DateTimeImmutable('2026-12-18 10:00:00');

        [$cycle, $customer, $shop] = $this->createCycle();

        $configuration = $this->createEnabledConfiguration();

        $this->cycleRepository
            ->expects(self::once())
            ->method('findDueCycles')
            ->with($now, 100)
            ->willReturn([$cycle]);

        $this->ledgerEntryRepository
            ->expects(self::once())
            ->method('getBalance')
            ->with($customer)
            ->willReturn(5000);

        $this->configurationRepository
            ->expects(self::once())
            ->method('findEnabledByShop')
            ->with($shop)
            ->willReturn($configuration);

        $result = $this->processor->processDueCycles($now);

        self::assertCount(1, $result);
        self::assertSame($cycle, $result[0]);
    }

    public function testItDoesNotReturnCycleOutsideSendingWindow(): void
    {
        $now = new \DateTimeImmutable('2026-12-18 21:00:00');

        [$cycle, $customer, $shop] = $this->createCycle();

        $configuration = $this->createEnabledConfiguration();

        $this->cycleRepository
            ->method('findDueCycles')
            ->willReturn([$cycle]);

        $this->ledgerEntryRepository
            ->method('getBalance')
            ->with($customer)
            ->willReturn(5000);

        $this->configurationRepository
            ->method('findEnabledByShop')
            ->with($shop)
            ->willReturn($configuration);

        $result = $this->processor->processDueCycles($now);

        self::assertCount(0, $result);
    }

    public function testItIgnoresCustomerWithoutPhoneNumber(): void
    {
        $now = new \DateTimeImmutable('2026-12-18 10:00:00');

        [$cycle, $customer] = $this->createCycle(phone: '   ');

        $this->cycleRepository
            ->method('findDueCycles')
            ->willReturn([$cycle]);

        $this->ledgerEntryRepository
            ->method('getBalance')
            ->with($customer)
            ->willReturn(5000);

        $this->configurationRepository
            ->expects(self::never())
            ->method('findEnabledByShop');

        $result = $this->processor->processDueCycles($now);

        self::assertCount(0, $result);
    }

    public function testItCompletesCyclesWhenCustomerHasNoDebt(): void
    {
        $now = new \DateTimeImmutable('2026-12-18 10:00:00');

        [$cycle, $customer] = $this->createCycle();

        $this->cycleRepository
            ->method('findDueCycles')
            ->willReturn([$cycle]);

        $this->ledgerEntryRepository
            ->expects(self::once())
            ->method('getBalance')
            ->with($customer)
            ->willReturn(0);

        $this->cycleRepository
            ->expects(self::once())
            ->method('findActiveByCustomer')
            ->with($customer)
            ->willReturn([$cycle]);

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $result = $this->processor->processDueCycles($now);

        self::assertCount(0, $result);
        self::assertSame(
            \App\Enum\Reminder\SmsReminderCycleStatusEnum::COMPLETED,
            $cycle->getStatus()
        );
        self::assertSame($now, $cycle->getCompletedAt());
        self::assertNull($cycle->getNextSendAt());
    }

    public function testItRejectsInvalidLimit(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->processor->processDueCycles(limit: 0);
    }

    /**
     * @return array{SmsReminderCycle, Customer, Shop}
     */
    private function createCycle(
        string $phone = '0612345678',
    ): array {
        $shop = $this->createMock(Shop::class);

        $customer = $this->createMock(Customer::class);
        $customer
            ->method('getPhone')
            ->willReturn($phone);

        $customer
            ->method('getShop')
            ->willReturn($shop);

        $rule = $this->createMock(SmsReminderRule::class);

        $cycle = new SmsReminderCycle();
        $cycle
            ->setCustomer($customer)
            ->setRule($rule);

        return [$cycle, $customer, $shop];
    }

    private function createEnabledConfiguration(): ShopSmsConfiguration
    {
        $configuration = new ShopSmsConfiguration();

        $configuration
            ->setEnabled(true)
            ->setSendingStartTime('08:00')
            ->setSendingEndTime('20:00');

        return $configuration;
    }
}
