<?php

declare(strict_types=1);

namespace App\Tests\Integration\Reminder;

use App\Entity\Customer;
use App\Entity\Shop;
use App\Entity\ShopSmsConfiguration;
use App\Entity\SmsReminderCycle;
use App\Entity\SmsReminderRule;
use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Enum\Reminder\SmsReminderCycleStatusEnum;
use App\Enum\Reminder\SmsReminderFrequencyEnum;
use App\Manager\SmsMessageManager;
use App\Manager\SmsReminderDispatcher;
use App\Manager\SmsReminderManager;
use App\Manager\SmsReminderProcessor;
use App\MessageHandler\SendSmsHandler;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\SmsSenderInterface;
use App\Notification\Sms\SmsSendResult;
use App\Repository\SmsReminderCycleRepository;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\LedgerEntryFactory;
use App\Tests\Factory\ShopFactory;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class SmsReminderWorkflowTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private InMemoryTransport $transport;
    private Container $container;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        self::bootKernel();

        $this->container = self::getContainer();

        $this->entityManager = $this->container->get(EntityManagerInterface::class);

        $this->transport = $this->container->get('messenger.transport.async');

        $this->entityManager->getConnection()->beginTransaction();

        $this->transport->reset();
    }

    /**
     * @throws Exception
     */
    protected function tearDown(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    /**
     * @throws \DateMalformedStringException
     * @throws \Throwable
     * @throws ExceptionInterface
     */
    public function testReminderWorkflowSendsSmsAndCompletesCycle(): void
    {
        $now = new \DateTimeImmutable('2026-12-18 12:00:00');

        // -------------------------------------------------
        // 1. Création de la boutique et du client
        // -------------------------------------------------
        /** @var Shop $shop */
        $shop = ShopFactory::new()->create();
        /** @var Customer $customer */
        $customer = CustomerFactory::new()->with(['shop' => $shop])->create();
        $customer->setFirstname('Jean')->setPhone('+33612345678');

        $this->entityManager->flush();

        // -------------------------------------------------
        // 2. Création d'une dette de 15 €
        // -------------------------------------------------
        $this->createDebt(
            $customer,
            1500,
            $now->modify('-8 days'),
        );

        // -------------------------------------------------
        // 3. Configuration SMS de la boutique
        // -------------------------------------------------
        $configuration = (new ShopSmsConfiguration())
            ->setShop($shop)
            ->setEnabled(true)
            ->setSendingStartTime('08:00')
            ->setSendingEndTime('20:00');

        $this->entityManager->persist($configuration);

        // -------------------------------------------------
        // 4. Création de la règle de rappel
        // -------------------------------------------------
        $rule = (new SmsReminderRule())
            ->setShop($shop)
            ->setName('Relance après 7 jours')
            ->setEnabled(true)
            ->setDaysAfterReferenceDate(7)
            ->setMinAmountInCents(1000)
            ->setMaxAmountInCents(null)
            ->setFrequency(SmsReminderFrequencyEnum::ONE_TIME)
            ->setMessageTemplate('Bonjour {firstname}, votre solde chez {shopName} est de {balance}.');

        $this->entityManager->persist($rule);
        $this->entityManager->flush();

        // -------------------------------------------------
        // 5. Création automatique du cycle de rappel
        // -------------------------------------------------
        /** @var SmsReminderManager $reminderManager */
        $reminderManager = $this->getService(SmsReminderManager::class);
        $reminderManager->processCustomer($customer, $now);

        /** @var SmsReminderCycleRepository $cycleRepository */
        $cycleRepository = $this->entityManager->getRepository(SmsReminderCycle::class);

        /** @var SmsReminderCycle|null $cycle */
        $cycle = $cycleRepository->findOneBy([
            'customer' => $customer,
            'rule' => $rule,
        ]);

        self::assertNotNull($cycle);
        self::assertSame(SmsReminderCycleStatusEnum::ACTIVE, $cycle->getStatus());
        self::assertSame(0, $cycle->getSentCount());

        // Le rappel doit être arrivé à échéance.
        self::assertNotNull($cycle->getNextSendAt());
        self::assertLessThanOrEqual(
            $now,
            $cycle->getNextSendAt(),
        );

        // -------------------------------------------------
        // 6. Détection des cycles échus
        // -------------------------------------------------
        /** @var SmsReminderProcessor $processor */
        $processor = $this->getService(SmsReminderProcessor::class);
        $eligibleCycles = $processor->processDueCycles($now);

        self::assertCount(1, $eligibleCycles);
        self::assertSame($cycle, $eligibleCycles[0]);

        // -------------------------------------------------
        // 7. Création du SMS et dispatch Messenger
        // -------------------------------------------------
        /** @var SmsReminderDispatcher $dispatcher */
        $dispatcher = $this->getService(SmsReminderDispatcher::class);
        $dispatchedCount = $dispatcher->dispatchEligibleCycles($eligibleCycles, $now);

        self::assertSame(1, $dispatchedCount);

        // Le cycle ne doit plus être repris avant le traitement.
        self::assertNull($cycle->getNextSendAt());

        /** @var Envelope[] $envelopes */
        $envelopes = $this->transport->get();
        self::assertCount(1, $envelopes);

        $command = $envelopes[0]->getMessage();

        self::assertInstanceOf(SmsMessageCommand::class, $command);

        // -------------------------------------------------
        // 8. Vérification du SMS enregistré en base
        // -------------------------------------------------
        /** @var SmsMessageManager $smsMessageManager */
        $smsMessageManager = $this->getService(SmsMessageManager::class);
        $smsMessageId = $command->smsMessageId;
        $smsMessage = $smsMessageManager->getSmsMessageByUuid($smsMessageId);

        self::assertNotNull($smsMessage);
        self::assertSame(SmsMessageStatusEnum::PENDING, $smsMessage->getStatus());
        self::assertSame('+33612345678', $smsMessage->getPhoneNumber());
        self::assertSame($cycle, $smsMessage->getCycle());

        self::assertStringContainsString('Bonjour Jean', $smsMessage->getContent());
        self::assertStringContainsString($shop->getName(), $smsMessage->getContent());

        // -------------------------------------------------
        // 9. Traitement de la commande SMS
        // -------------------------------------------------
        $sender = $this->createMock(SmsSenderInterface::class);
        $sender
            ->expects(self::once())
            ->method('send')
            ->with('+33612345678', $smsMessage->getContent())
            ->willReturn(SmsSendResult::success('provider-123'));

        $this->container->set(SmsSenderInterface::class, $sender);

        /** @var SendSmsHandler $handler */
        $handler = $this->getService(SendSmsHandler::class);
        $handler($command);

        // -------------------------------------------------
        // 10. Vérification finale en base
        // -------------------------------------------------
        $this->entityManager->clear();

        $smsMessage = $smsMessageManager->getSmsMessageByUuid($smsMessageId);

        self::assertNotNull($smsMessage);
        self::assertSame(SmsMessageStatusEnum::SENT, $smsMessage->getStatus());
        self::assertSame('provider-123', $smsMessage->getProviderMessageId());
        self::assertSame(1, $smsMessage->getAttemptCount());
        self::assertNotNull($smsMessage->getSentAt());
        self::assertNull($smsMessage->getErrorMessage());

        /** @var SmsReminderCycle|null $cycle */
        $cycle = $cycleRepository->findOneBy([
            'customer' => $customer,
            'rule' => $rule,
        ]);

        self::assertNotNull($cycle);
        self::assertSame(SmsReminderCycleStatusEnum::COMPLETED, $cycle->getStatus());
        self::assertSame(1, $cycle->getSentCount());
        self::assertNotNull($cycle->getLastSentAt());
        self::assertNotNull($cycle->getCompletedAt());
        self::assertNull($cycle->getNextSendAt());
    }

    /**
     * @throws \Throwable
     */
    private function createDebt(
        Customer $customer,
        int $amount,
        ?\DateTimeImmutable $occurredAt = null,
    ): void {
        LedgerEntryFactory::new()
             ->debt()
             ->with([
                 'shop' => $customer->getShop(),
                 'customer' => $customer,
                 'amountInCents' => $amount,
                 'occurredAt' => $occurredAt,
             ])
             ->create();
    }

    private function getService(string $serviceId)
    {
        return $this->container->get($serviceId);
    }
}
