<?php

namespace App\MessageHandler;

use App\Entity\SmsMessage;
use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Manager\SmsMessageManager;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\SmsSenderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendSmsHandler
{
    public function __construct(
        private SmsSenderInterface $smsSender,
        private SmsMessageManager $smsMessageManager,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws \Throwable
     */
    public function __invoke(SmsMessageCommand $command): void
    {
        $smsMessage = $this->smsMessageManager->getSmsMessageByUuid($command->smsMessageId);

        if (!$smsMessage instanceof SmsMessage) {
            $this->logger->error('Sms message not found', ['smsMessageId' => $command->smsMessageId]);

            return;
        }

        // Ne jamais renvoyer un SMS déjà envoyé ou annulé.
        if (in_array($smsMessage->getStatus(), [SmsMessageStatusEnum::SENT, SmsMessageStatusEnum::PROCESSING, SmsMessageStatusEnum::CANCELLED], true)) {
            $this->logger->debug('SMS sending skipped.', [
                'smsMessageId' => $command->smsMessageId,
                'status' => $smsMessage->getStatus()?->value,
            ]);

            return;
        }

        try {
            // Save begin of attempt
            $smsMessage
                ->setStatus(SmsMessageStatusEnum::PROCESSING)
                ->setAttemptCount($smsMessage->getAttemptCount() + 1)
                ->setSentAt(null)
                ->setErrorMessage(null);

            $this->smsMessageManager->flush();

            // Call provider API Rest
            $result = $this->smsSender->send($smsMessage->getPhoneNumber(), $smsMessage->getContent());
            if (!$result->success) {
                $smsMessage->setStatus($result->getStatus());

                throw new \RuntimeException($result->errorMessage ?? 'SMS provider returned an unknown error.');
            }

            // Save end of attempt
            $smsMessage
                ->setStatus(SmsMessageStatusEnum::SENT)
                ->setSentAt(new \DateTimeImmutable())
                ->setProviderMessageId($result->providerMessageId)
                ->setErrorMessage(null);

            $this->smsMessageManager->flush();

            $this->logger->debug('SMS successfully sent.', [
                'smsMessageId' => $smsMessage->getUuid()->toRfc4122(),
                'providerMessageId' => $result->providerMessageId,
                'attemptCount' => $smsMessage->getAttemptCount(),
            ]);
        } catch (\Throwable $exception) {
            $status = $smsMessage->getStatus();
            $smsMessage
                ->setStatus(SmsMessageStatusEnum::PROCESSING === $status ? SmsMessageStatusEnum::FAILED : $status)
                ->setErrorMessage($exception->getMessage());

            $this->smsMessageManager->flush();

            $this->logger->error('SMS sending failed.', [
                'smsMessageId' => $smsMessage->getUuid()->toRfc4122(),
                'attemptCount' => $smsMessage->getAttemptCount(),
                'error' => $exception->getMessage(),
            ]);

            // Important : Messenger doit recevoir l'exception
            // pour déclencher sa stratégie de retry.
            throw $exception;
        }
    }
}
