<?php

namespace App\Tests\Integration\MessageHandler;

use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Manager\SmsMessageManager;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\SmsSenderInterface;
use App\Notification\Sms\SmsSendResult;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Messenger\MessageBusInterface;

final class SendSmsRetryTest extends KernelTestCase
{
    public function testSmsIsRetriedAfterProviderFailure(): void
    {
        self::bootKernel();

        $container = static::getContainer();

        $entityManager = $container->get(EntityManagerInterface::class);
        $smsMessageManager = $container->get(SmsMessageManager::class);

        $transport = $container->get('messenger.transport.async');
        $transport->reset();

        $sender = $this->createMock(SmsSenderInterface::class);

        // Première tentative : échec.
        // Deuxième tentative : succès.
        $sender
            ->expects(self::exactly(2))
            ->method('send')
            ->with(
                '+33612345678',
                'Votre solde CreditBook est de 15 euros.'
            )
            ->willReturnOnConsecutiveCalls(
                SmsSendResult::failure('Provider unavailable'),
                SmsSendResult::success('provider-123')
            );

        $container->set(SmsSenderInterface::class, $sender);

        $smsMessage = $smsMessageManager->create(
            phoneNumber: '+33612345678',
            content: 'Votre solde CreditBook est de 15 euros.'
        );

        $smsMessageId = $smsMessage->getUuid()->toRfc4122();

        // Envoyer la commande dans le transport async.
        $container->get(MessageBusInterface::class)->dispatch(new SmsMessageCommand($smsMessageId));

        // Lancer un vrai worker Messenger.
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

        // Recharger le SMS depuis la base.
        $entityManager->clear();

        $smsMessage = $smsMessageManager->getSmsMessageByUuid($smsMessageId);

        self::assertNotNull($smsMessage);

        // La deuxième tentative a réussi.
        self::assertSame(SmsMessageStatusEnum::SENT, $smsMessage->getStatus());

        self::assertSame(2, $smsMessage->getAttemptCount());
        self::assertSame('provider-123', $smsMessage->getProviderMessageId());
        self::assertNull($smsMessage->getErrorMessage());
        self::assertNotNull($smsMessage->getSentAt());
    }
}
