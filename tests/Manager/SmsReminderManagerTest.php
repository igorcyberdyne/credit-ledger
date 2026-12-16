<?php

declare(strict_types=1);

namespace App\Tests\Manager;

use App\Entity\Customer;
use App\Entity\Shop;
use App\Entity\ShopSmsConfiguration;
use App\Entity\SmsReminderCycle;
use App\Entity\SmsReminderRule;
use App\Enum\Reminder\SmsReminderCycleStatusEnum;
use App\Manager\SmsReminderManager;
use App\Repository\LedgerEntryRepository;
use App\Repository\ShopSmsConfigurationRepository;
use App\Repository\SmsReminderCycleRepository;
use App\Repository\SmsReminderRuleRepository;
use App\Tests\Tools\BasicTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class SmsReminderManagerTest extends BasicTestCase
{
    private LedgerEntryRepository $ledgerEntryRepository;
    private SmsReminderCycleRepository $cycleRepository;
    private SmsReminderRuleRepository $ruleRepository;
    private ShopSmsConfigurationRepository $configurationRepository;
    private EntityManagerInterface $entityManager;

    private SmsReminderManager $manager;

    protected function setUp(): void
    {
        $this->ledgerEntryRepository = $this->createMock(
            LedgerEntryRepository::class
        );

        $this->cycleRepository = $this->createMock(
            SmsReminderCycleRepository::class
        );

        $this->ruleRepository = $this->createMock(
            SmsReminderRuleRepository::class
        );

        $this->configurationRepository = $this->createMock(
            ShopSmsConfigurationRepository::class
        );

        $this->entityManager = $this->createMock(
            EntityManagerInterface::class
        );

        $this->manager = new SmsReminderManager(
            $this->ledgerEntryRepository,
            $this->cycleRepository,
            $this->ruleRepository,
            $this->configurationRepository,
            $this->entityManager,
        );
    }

    public function testItDoesNotCreateCycleWhenCustomerHasNoDebt(): void
    {
        $customer = $this->createMock(Customer::class);
        $now = new \DateTimeImmutable('2026-12-12 10:00:00');

        $this->ledgerEntryRepository
            ->expects(self::once())
            ->method('getBalance')
            ->with($customer)
            ->willReturn(0);

        $activeCycle = new SmsReminderCycle();

        $this->cycleRepository
            ->expects(self::once())
            ->method('findActiveByCustomer')
            ->with($customer)
            ->willReturn([$activeCycle]);

        $this->cycleRepository
            ->expects(self::never())
            ->method('findActiveByCustomerAndRule');

        $this->entityManager
            ->expects(self::never())
            ->method('persist');

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $this->manager->processCustomer($customer, $now);

        self::assertSame(
            SmsReminderCycleStatusEnum::COMPLETED,
            $activeCycle->getStatus()
        );

        self::assertSame($now, $activeCycle->getCompletedAt());
        self::assertNull($activeCycle->getNextSendAt());
    }

    public function testItCreatesCycleWhenDebtIsEligible(): void
    {
        $customer = $this->createMock(Customer::class);
        $shop = $this->createMock(Shop::class);

        $customer->method('getShop')->willReturn($shop);

        $referenceDate = new \DateTimeImmutable('2026-12-01 09:00:00');
        $now = new \DateTimeImmutable('2026-12-12 10:00:00');

        $rule = $this->createRule(
            minAmount: 1000,
            maxAmount: 10000,
            daysAfterCreation: 7,
        );

        $this->ledgerEntryRepository
            ->method('getBalance')
            ->with($customer)
            ->willReturn(5000);

        $this->ledgerEntryRepository
            ->method('getCurrentDebtCycleReferenceDate')
            ->with($customer)
            ->willReturn($referenceDate);

        $this->configurationRepository
            ->expects(self::once())
            ->method('findEnabledByShop')
            ->with($shop)
            ->willReturn(new ShopSmsConfiguration());

        $this->ruleRepository
            ->expects(self::once())
            ->method('findEnabledByShop')
            ->with($shop)
            ->willReturn([$rule]);

        $this->cycleRepository
            ->expects(self::once())
            ->method('findActiveByCustomerAndRule')
            ->with($customer, $rule)
            ->willReturn(null);

        $createdCycle = null;

        $this->entityManager
            ->expects(self::once())
            ->method('persist')
            ->with(self::callback(
                function (SmsReminderCycle $cycle) use (&$createdCycle): bool {
                    $createdCycle = $cycle;

                    return true;
                }
            ));

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $this->manager->processCustomer($customer, $now);

        self::assertInstanceOf(SmsReminderCycle::class, $createdCycle);
        self::assertSame($customer, $createdCycle->getCustomer());
        self::assertSame($rule, $createdCycle->getRule());
        self::assertSame($referenceDate, $createdCycle->getReferenceDate());
        self::assertSame($now, $createdCycle->getStartedAt());

        self::assertSame(
            SmsReminderCycleStatusEnum::ACTIVE,
            $createdCycle->getStatus()
        );

        self::assertEquals(
            $referenceDate->modify('+7 days'),
            $createdCycle->getNextSendAt()
        );
    }

    public function testItDoesNotCreateCycleWhenDebtIsBelowMinimum(): void
    {
        $customer = $this->createMock(Customer::class);
        $shop = $this->createMock(Shop::class);

        $customer->method('getShop')->willReturn($shop);

        $rule = $this->createRule(
            minAmount: 5000,
            maxAmount: null,
        );

        $this->ledgerEntryRepository
            ->method('getBalance')
            ->willReturn(3000);

        $this->ledgerEntryRepository
            ->method('getCurrentDebtCycleReferenceDate')
            ->willReturn(new \DateTimeImmutable('2026-12-01'));

        $this->configurationRepository
            ->method('findEnabledByShop')
            ->willReturn(new ShopSmsConfiguration());

        $this->ruleRepository
            ->method('findEnabledByShop')
            ->willReturn([$rule]);

        $this->cycleRepository
            ->method('findActiveByCustomerAndRule')
            ->willReturn(null);

        $this->entityManager
            ->expects(self::never())
            ->method('persist');

        $this->manager->processCustomer(
            $customer,
            new \DateTimeImmutable('2026-12-12')
        );
    }

    public function testItDoesNotCreateCycleWhenDebtExceedsMaximum(): void
    {
        $customer = $this->createMock(Customer::class);
        $shop = $this->createMock(Shop::class);

        $customer->method('getShop')->willReturn($shop);

        $rule = $this->createRule(
            minAmount: 1000,
            maxAmount: 5000,
        );

        $this->ledgerEntryRepository
            ->method('getBalance')
            ->willReturn(8000);

        $this->ledgerEntryRepository
            ->method('getCurrentDebtCycleReferenceDate')
            ->willReturn(new \DateTimeImmutable('2026-12-01'));

        $this->configurationRepository
            ->method('findEnabledByShop')
            ->willReturn(new ShopSmsConfiguration());

        $this->ruleRepository
            ->method('findEnabledByShop')
            ->willReturn([$rule]);

        $this->cycleRepository
            ->method('findActiveByCustomerAndRule')
            ->willReturn(null);

        $this->entityManager
            ->expects(self::never())
            ->method('persist');

        $this->manager->processCustomer(
            $customer,
            new \DateTimeImmutable('2026-12-12')
        );
    }

    public function testItDoesNotCreateDuplicateActiveCycle(): void
    {
        $customer = $this->createMock(Customer::class);
        $shop = $this->createMock(Shop::class);

        $customer->method('getShop')->willReturn($shop);

        $rule = $this->createRule();

        $existingCycle = new SmsReminderCycle();

        $this->ledgerEntryRepository
            ->method('getBalance')
            ->willReturn(5000);

        $this->ledgerEntryRepository
            ->method('getCurrentDebtCycleReferenceDate')
            ->willReturn(new \DateTimeImmutable('2026-12-01'));

        $this->configurationRepository
            ->method('findEnabledByShop')
            ->willReturn(new ShopSmsConfiguration());

        $this->ruleRepository
            ->method('findEnabledByShop')
            ->willReturn([$rule]);

        $this->cycleRepository
            ->expects(self::once())
            ->method('findActiveByCustomerAndRule')
            ->with($customer, $rule)
            ->willReturn($existingCycle);

        $this->entityManager
            ->expects(self::never())
            ->method('persist');

        $this->manager->processCustomer(
            $customer,
            new \DateTimeImmutable('2026-12-12')
        );
    }

    public function testItDoesNotCreateCycleWhenSmsConfigurationIsDisabled(): void
    {
        $customer = $this->createMock(Customer::class);
        $shop = $this->createMock(Shop::class);

        $customer->method('getShop')->willReturn($shop);

        $this->ledgerEntryRepository
            ->method('getBalance')
            ->willReturn(5000);

        $this->configurationRepository
            ->expects(self::once())
            ->method('findEnabledByShop')
            ->with($shop)
            ->willReturn(null);

        $this->ruleRepository
            ->expects(self::never())
            ->method('findEnabledByShop');

        $this->entityManager
            ->expects(self::never())
            ->method('persist');

        $this->manager->processCustomer(
            $customer,
            new \DateTimeImmutable('2026-12-12')
        );
    }

    private function createRule(
        int $minAmount = 0,
        ?int $maxAmount = null,
        int $daysAfterCreation = 7,
    ): SmsReminderRule {
        $rule = new SmsReminderRule();

        $rule
            ->setName('Relance après 7 jours')
            ->setMessageTemplate('Bonjour, vous avez une dette.')
            ->setMinAmountInCents($minAmount)
            ->setMaxAmountInCents($maxAmount)
            ->setDaysAfterCreation($daysAfterCreation);

        return $rule;
    }
}
