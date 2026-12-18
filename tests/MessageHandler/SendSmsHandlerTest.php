<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\SmsMessage;
use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Manager\SmsMessageManager;
use App\MessageHandler\SendSmsHandler;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\SmsSenderInterface;
use App\Notification\Sms\SmsSendResult;
use App\Repository\SmsMessageRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SendSmsHandlerTest extends TestCase
{
    private function createSmsMessage(): SmsMessage
    {
        return (new SmsMessage())
            ->setPhoneNumber('+33612345678')
            ->setContent('Votre solde CreditBook a été mis à jour.');
    }

    private function createHandler(
        SmsMessageRepository $repository,
        EntityManagerInterface $entityManager,
        SmsSenderInterface $sender,
        LoggerInterface $logger,
    ): SendSmsHandler {
        $manager = new SmsMessageManager(
            $entityManager,
            $repository,
        );

        return new SendSmsHandler(
            $sender,
            $manager,
            $logger,
        );
    }

    /**
     * @throws \Throwable
     */
    public function testSuccessfullySendsSms(): void
    {
        $smsMessage = $this->createSmsMessage();
        $uuid = $smsMessage->getUuid()->toRfc4122();

        $repository = $this->createMock(SmsMessageRepository::class);
        $repository
            ->expects(self::once())
            ->method('findOneBy')
            ->with(['uuid' => $uuid])
            ->willReturn($smsMessage);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::exactly(2))
            ->method('flush');

        $sender = $this->createMock(SmsSenderInterface::class);
        $sender
            ->expects(self::once())
            ->method('send')
            ->with(
                '+33612345678',
                'Votre solde CreditBook a été mis à jour.'
            )
            ->willReturn(SmsSendResult::success('provider-123'));

        $handler = $this->createHandler(
            $repository,
            $entityManager,
            $sender,
            $this->createMock(LoggerInterface::class),
        );

        $handler(new SmsMessageCommand($uuid));

        self::assertSame(SmsMessageStatusEnum::SENT, $smsMessage->getStatus());
        self::assertSame(1, $smsMessage->getAttemptCount());
        self::assertSame('provider-123', $smsMessage->getProviderMessageId());
        self::assertNotNull($smsMessage->getSentAt());
        self::assertNull($smsMessage->getErrorMessage());
    }

    /**
     * @throws \Throwable
     */
    public function testDoesNothingWhenSmsMessageDoesNotExist(): void
    {
        $uuid = '01900000-0000-7000-8000-000000000001';

        $repository = $this->createMock(SmsMessageRepository::class);
        $repository
            ->expects(self::once())
            ->method('findOneBy')
            ->with(['uuid' => $uuid])
            ->willReturn(null);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::never())
            ->method('flush');

        $sender = $this->createMock(SmsSenderInterface::class);
        $sender
            ->expects(self::never())
            ->method('send');

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects(self::once())
            ->method('error');

        $handler = $this->createHandler(
            $repository,
            $entityManager,
            $sender,
            $logger,
        );

        $handler(new SmsMessageCommand($uuid));
    }

    public function testDoesNotSendSmsWhenAlreadySent(): void
    {
        $this->assertSmsIsNotSentForStatus(SmsMessageStatusEnum::SENT);
    }

    public function testDoesNotSendSmsWhenAlreadyProcessing(): void
    {
        $this->assertSmsIsNotSentForStatus(SmsMessageStatusEnum::PROCESSING);
    }

    public function testDoesNotSendSmsWhenCancelled(): void
    {
        $this->assertSmsIsNotSentForStatus(SmsMessageStatusEnum::CANCELLED);
    }

    /**
     * @throws \Throwable
     */
    private function assertSmsIsNotSentForStatus(
        SmsMessageStatusEnum $status,
    ): void {
        $smsMessage = $this->createSmsMessage();
        $smsMessage->setStatus($status);

        $uuid = $smsMessage->getUuid()->toRfc4122();

        $repository = $this->createMock(SmsMessageRepository::class);
        $repository
            ->method('findOneBy')
            ->willReturn($smsMessage);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::never())
            ->method('flush');

        $sender = $this->createMock(SmsSenderInterface::class);
        $sender
            ->expects(self::never())
            ->method('send');

        $handler = $this->createHandler(
            $repository,
            $entityManager,
            $sender,
            $this->createMock(LoggerInterface::class),
        );

        $handler(new SmsMessageCommand($uuid));

        self::assertSame($status, $smsMessage->getStatus());
        self::assertSame(0, $smsMessage->getAttemptCount());
    }

    public function testMarksSmsAsFailedWhenProviderReturnsFailure(): void
    {
        $smsMessage = $this->createSmsMessage();
        $uuid = $smsMessage->getUuid()->toRfc4122();

        $repository = $this->createMock(SmsMessageRepository::class);
        $repository
            ->method('findOneBy')
            ->willReturn($smsMessage);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::exactly(2))
            ->method('flush');

        $sender = $this->createMock(SmsSenderInterface::class);
        $sender
            ->expects(self::once())
            ->method('send')
            ->willReturn(SmsSendResult::failure('Provider unavailable'));

        $handler = $this->createHandler(
            $repository,
            $entityManager,
            $sender,
            $this->createMock(LoggerInterface::class),
        );

        try {
            $handler(new SmsMessageCommand($uuid));
            self::fail('An exception should have been thrown.');
        } catch (\Throwable $exception) {
            self::assertSame(\RuntimeException::class, get_class($exception));
            self::assertSame('Provider unavailable', $exception->getMessage());
        }

        self::assertSame(SmsMessageStatusEnum::FAILED, $smsMessage->getStatus());
        self::assertSame(1, $smsMessage->getAttemptCount());
        self::assertSame('Provider unavailable', $smsMessage->getErrorMessage());
        self::assertNull($smsMessage->getSentAt());
    }

    public function testMarksSmsAsFailedAndRethrowsProviderException(): void
    {
        $smsMessage = $this->createSmsMessage();
        $uuid = $smsMessage->getUuid()->toRfc4122();

        $repository = $this->createMock(SmsMessageRepository::class);
        $repository
            ->method('findOneBy')
            ->willReturn($smsMessage);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::exactly(2))
            ->method('flush');

        $sender = $this->createMock(SmsSenderInterface::class);
        $sender
            ->expects(self::once())
            ->method('send')
            ->willThrowException(new \RuntimeException('Network error'));

        $handler = $this->createHandler(
            $repository,
            $entityManager,
            $sender,
            $this->createMock(LoggerInterface::class),
        );

        try {
            $handler(new SmsMessageCommand($uuid));
            self::fail('The provider exception should have been rethrown.');
        } catch (\Throwable $exception) {
            self::assertSame(\RuntimeException::class, get_class($exception));
            self::assertSame('Network error', $exception->getMessage());
        }

        self::assertSame(SmsMessageStatusEnum::FAILED, $smsMessage->getStatus());
        self::assertSame(1, $smsMessage->getAttemptCount());
        self::assertSame('Network error', $smsMessage->getErrorMessage());
        self::assertNull($smsMessage->getSentAt());
    }
}
