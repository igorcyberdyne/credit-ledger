<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\SmsMessage;
use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Manager\SmsMessageManager;
use App\Manager\SmsReminderManager;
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
        private SmsReminderManager $smsReminderManager,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws \Throwable
     */
    public function __invoke(SmsMessageCommand $command): void
    {
        $smsMessage = $this->smsMessageManager->getSmsMessageByUuid(
            $command->smsMessageId
        );

        if (!$smsMessage instanceof SmsMessage) {
            $this->logger->error('SMS message not found.', [
                'smsMessageId' => $command->smsMessageId,
            ]);

            return;
        }

        // Ne pas traiter les SMS déjà envoyés, en cours ou annulés.
        if (in_array(
            $smsMessage->getStatus(),
            [
                SmsMessageStatusEnum::SENT,
                SmsMessageStatusEnum::PROCESSING,
                SmsMessageStatusEnum::CANCELLED,
            ],
            true
        )) {
            $this->logger->debug('SMS sending skipped.', [
                'smsMessageId' => $command->smsMessageId,
                'status' => $smsMessage->getStatus()?->value,
            ]);

            return;
        }

        // 1. Enregistrer le début de la tentative.
        $smsMessage
            ->setStatus(SmsMessageStatusEnum::PROCESSING)
            ->setAttemptCount($smsMessage->getAttemptCount() + 1)
            ->setSentAt(null)
            ->setErrorMessage(null);

        // Aucun appel fournisseur si cette sauvegarde échoue.
        $this->smsMessageManager->flush();

        // 2. Appel fournisseur pour envoyer le SMS.
        try {
            $result = $this->smsSender->send(
                $smsMessage->getPhoneNumber(),
                $smsMessage->getContent()
            );

            if (!$result->success) {
                throw new \RuntimeException($result->errorMessage ?? 'SMS provider returned an unknown error.');
            }
        } catch (\Throwable $exception) {
            $this->handleSendingFailure($smsMessage, $exception);

            throw $exception;
        }

        // 3. Confirmer l'envoi.
        $sentAt = new \DateTimeImmutable();

        $smsMessage
            ->setStatus(SmsMessageStatusEnum::SENT)
            ->setSentAt($sentAt)
            ->setProviderMessageId($result->providerMessageId)
            ->setErrorMessage(null);

        // 4. Mettre à jour le cycle de rappel, si le SMS en dépend.
        $cycle = $smsMessage->getCycle();
        if (null !== $cycle) {
            $this->smsReminderManager->onReminderSent($cycle, $sentAt);
        }

        // Sauvegarder ensemble le SMS et le cycle.
        $this->smsMessageManager->flush();

        $this->logger->info('SMS successfully sent.', [
            'smsMessageId' => $smsMessage->getUuid()->toRfc4122(),
            'providerMessageId' => $result->providerMessageId,
            'attemptCount' => $smsMessage->getAttemptCount(),
        ]);
    }

    private function handleSendingFailure(
        SmsMessage $smsMessage,
        \Throwable $exception,
    ): void {
        $smsMessage
            ->setStatus(SmsMessageStatusEnum::FAILED)
            ->setErrorMessage($exception->getMessage());

        try {
            $this->smsMessageManager->flush();
        } catch (\Throwable $persistenceException) {
            $this->logger->critical('Unable to persist SMS sending failure.', [
                'smsMessageId' => $smsMessage->getUuid()->toRfc4122(),
                'error' => $persistenceException->getMessage(),
            ]);
        }

        $this->logger->error('SMS sending failed.', [
            'smsMessageId' => $smsMessage->getUuid()->toRfc4122(),
            'attemptCount' => $smsMessage->getAttemptCount(),
            'error' => $exception->getMessage(),
        ]);
    }
}
