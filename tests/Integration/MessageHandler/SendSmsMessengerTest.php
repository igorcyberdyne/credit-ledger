<?php

namespace App\Tests\Integration\MessageHandler;

use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Manager\SmsMessageManager;
use App\MessageHandler\SendSmsHandler;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\SmsSenderInterface;
use App\Notification\Sms\SmsSendResult;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class SendSmsMessengerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private InMemoryTransport $transport;
    private SmsMessageManager $smsMessageManager;

    protected function setUp(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->transport = $container->get('messenger.transport.async');
        $this->smsMessageManager = $container->get(SmsMessageManager::class);

        $this->transport->reset();
    }

    public function testSmsCommandIsDispatchedAndProcessed(): void
    {
        $sender = $this->createMock(SmsSenderInterface::class);

        $sender
            ->expects(self::once())
            ->method('send')
            ->with(
                '+33612345678',
                'Votre solde CreditBook est de 15 euros.'
            )
            ->willReturn(SmsSendResult::success('provider-123'));

        static::getContainer()->set(SmsSenderInterface::class, $sender);

        $smsMessage = $this->smsMessageManager->create(
            phoneNumber: '+33612345678',
            content: 'Votre solde CreditBook est de 15 euros.'
        );

        $smsMessageId = $smsMessage->getUuid()->toRfc4122();

        // Dispatch dans le transport in-memory.
        $bus = static::getContainer()->get(MessageBusInterface::class);
        $bus->dispatch(new SmsMessageCommand($smsMessageId));

        // Vérifier que la commande a bien été envoyée.
        $envelopes = $this->transport->get();

        self::assertCount(1, $envelopes);

        $command = $envelopes[0]->getMessage();

        self::assertInstanceOf(SmsMessageCommand::class, $command);
        self::assertSame($smsMessageId, $command->smsMessageId);

        // Simuler la consommation de la commande.
        $handler = static::getContainer()->get(SendSmsHandler::class);
        $handler($command);

        // Vérifier le résultat en base.
        $this->entityManager->clear();

        $smsMessage = $this->smsMessageManager->getSmsMessageByUuid($smsMessageId);

        self::assertNotNull($smsMessage);
        self::assertSame(SmsMessageStatusEnum::SENT, $smsMessage->getStatus());
        self::assertSame('provider-123', $smsMessage->getProviderMessageId());
        self::assertSame(1, $smsMessage->getAttemptCount());
        self::assertNotNull($smsMessage->getSentAt());
    }
}
