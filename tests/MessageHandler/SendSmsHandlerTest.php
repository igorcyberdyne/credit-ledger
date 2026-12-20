<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Entity\SmsMessage;
use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Manager\SmsMessageManager;
use App\Manager\SmsReminderManager;
use App\MessageHandler\SendSmsHandler;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\SmsSenderInterface;
use App\Notification\Sms\SmsSendResult;
use App\Repository\LedgerEntryRepository;
use App\Repository\ShopSmsConfigurationRepository;
use App\Repository\SmsMessageRepository;
use App\Repository\SmsReminderCycleRepository;
use App\Repository\SmsReminderRuleRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SendSmsHandlerTest extends TestCase
{
    private function createSmsMessage(): SmsMessage
    {
        $smsMessage = new SmsMessage();

        return $smsMessage
            ->setPhoneNumber('+33612345678')
            ->setContent('Votre solde CreditBook a été mis à jour.')
            ->setIdempotencyKey($smsMessage->getUuid()->toRfc4122());
    }

    private function createHandler(
        SmsMessageRepository $repository,
        EntityManagerInterface $entityManager,
        SmsSenderInterface $sender,
        LoggerInterface $logger,
    ): SendSmsHandler {
        $messageManager = new SmsMessageManager(
            $entityManager,
            $repository,
        );

        $reminderManager = new SmsReminderManager(
            $this->createMock(LedgerEntryRepository::class),
            $this->createMock(SmsReminderCycleRepository::class),
            $this->createMock(SmsReminderRuleRepository::class),
            $this->createMock(ShopSmsConfigurationRepository::class),
            $entityManager,
        );

        return new SendSmsHandler(
            $sender,
            $messageManager,
            $reminderManager,
            $logger,
        );
    }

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

    private function assertSmsIsNotSentForStatus(
        SmsMessageStatusEnum $status,
    ): void {
        $smsMessage = $this->createSmsMessage();
        $smsMessage->setStatus($status);

        $uuid = $smsMessage->getUuid()->toRfc4122();

        $repository = $this->createMock(SmsMessageRepository::class);
        $repository
            ->expects(self::once())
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
        } catch (\RuntimeException $exception) {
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
        } catch (\RuntimeException $exception) {
            self::assertSame('Network error', $exception->getMessage());
        }

        self::assertSame(SmsMessageStatusEnum::FAILED, $smsMessage->getStatus());
        self::assertSame(1, $smsMessage->getAttemptCount());
        self::assertSame('Network error', $smsMessage->getErrorMessage());
        self::assertNull($smsMessage->getSentAt());
    }

    public function testCanRetrySmsAfterPreviousFailure(): void
    {
        $smsMessage = $this->createSmsMessage();
        $smsMessage
            ->setStatus(SmsMessageStatusEnum::FAILED)
            ->setAttemptCount(1)
            ->setErrorMessage('Previous failure');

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
            ->willReturn(SmsSendResult::success('provider-456'));

        $handler = $this->createHandler(
            $repository,
            $entityManager,
            $sender,
            $this->createMock(LoggerInterface::class),
        );

        $handler(new SmsMessageCommand($uuid));

        self::assertSame(SmsMessageStatusEnum::SENT, $smsMessage->getStatus());
        self::assertSame(2, $smsMessage->getAttemptCount());
        self::assertSame('provider-456', $smsMessage->getProviderMessageId());
        self::assertNull($smsMessage->getErrorMessage());
        self::assertNotNull($smsMessage->getSentAt());
    }

    public function testDoesNotCallProviderWhenInitialFlushFails(): void
    {
        $smsMessage = $this->createSmsMessage();
        $uuid = $smsMessage->getUuid()->toRfc4122();

        $repository = $this->createMock(SmsMessageRepository::class);
        $repository
            ->method('findOneBy')
            ->willReturn($smsMessage);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager
            ->expects(self::once())
            ->method('flush')
            ->willThrowException(new \RuntimeException('Database unavailable'));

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

        try {
            $handler(new SmsMessageCommand($uuid));
            self::fail('The database exception should have been rethrown.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Database unavailable', $exception->getMessage());
        }

        self::assertSame(SmsMessageStatusEnum::PROCESSING, $smsMessage->getStatus());
        self::assertSame(1, $smsMessage->getAttemptCount());
    }
}
