<?php

namespace App\Tests\Integration\MessageHandler;

use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Manager\SmsMessageManager;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\SmsSenderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class SendSmsFailureTransportTest extends KernelTestCase
{
    public function testSmsIsMovedToFailureTransportAfterMaxRetries(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $entityManager = $container->get(EntityManagerInterface::class);
        $smsMessageManager = $container->get(SmsMessageManager::class);

        /** @var InMemoryTransport $asyncTransport */
        $asyncTransport = $container->get('messenger.transport.async');

        /** @var InMemoryTransport $failedTransport */
        $failedTransport = $container->get('messenger.transport.failed');

        $asyncTransport->reset();
        $failedTransport->reset();

        $sender = $this->createMock(SmsSenderInterface::class);

        // Les deux tentatives échouent.
        $sender
            ->expects(self::exactly(2))
            ->method('send')
            ->willThrowException(
                new \RuntimeException('SMS provider unavailable')
            );

        $container->set(SmsSenderInterface::class, $sender);

        $smsMessage = $smsMessageManager->create(
            phoneNumber: '+33612345678',
            content: 'Votre solde CreditBook est de 15 euros.'
        );

        $smsMessageId = $smsMessage->getUuid()->toRfc4122();

        // Dispatch de la commande.
        $bus = $container->get(MessageBusInterface::class);

        $bus->dispatch(new SmsMessageCommand($smsMessageId));

        self::assertCount(1, $asyncTransport->get());
        self::assertCount(0, $failedTransport->get());

        // Consommer les messages avec le véritable worker Messenger.
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);

        $input = new ArrayInput([
            'command' => 'messenger:consume',
            'receivers' => ['async'],
            '--limit' => 2,
            '--sleep' => 0,
            '--time-limit' => 10,
            '--no-reset' => true,
            '--no-interaction' => true,
        ]);

        $output = new BufferedOutput();

        $exitCode = $application->run($input, $output);

        self::assertSame(0, $exitCode, $output->fetch());

        // Le transport async doit être vide.
        self::assertCount(0, $asyncTransport->get());

        // La commande doit être présente dans le transport failed.
        $failedMessages = $failedTransport->get();

        self::assertCount(1, $failedMessages);

        $failedCommand = $failedMessages[0]->getMessage();

        self::assertInstanceOf(SmsMessageCommand::class, $failedCommand);

        self::assertSame($smsMessageId, $failedCommand->smsMessageId);

        // Vérification de l'état persistant du SMS.
        $entityManager->clear();

        $smsMessage = $smsMessageManager->getSmsMessageByUuid($smsMessageId);

        self::assertNotNull($smsMessage);

        self::assertSame(SmsMessageStatusEnum::FAILED, $smsMessage->getStatus());

        self::assertSame(2, $smsMessage->getAttemptCount());

        self::assertSame('SMS provider unavailable', $smsMessage->getErrorMessage());

        self::assertNull($smsMessage->getSentAt());
    }
}
