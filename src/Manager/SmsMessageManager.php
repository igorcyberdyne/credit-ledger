<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\SmsMessage;
use App\Entity\SmsReminderCycle;
use App\Repository\SmsMessageRepository;
use Doctrine\ORM\EntityManagerInterface;

readonly class SmsMessageManager
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SmsMessageRepository $smsMessageRepository,
    ) {
    }

    public function create(
        string $phoneNumber,
        string $content,
        ?SmsReminderCycle $cycle = null,
        ?\DateTimeImmutable $scheduledAt = null,
        ?string $idempotencyKey = null,
        bool $flush = true,
    ): SmsMessage {
        $smsMessage = new SmsMessage();

        $smsMessage
            ->setPhoneNumber($phoneNumber)
            ->setContent($content)
            ->setIdempotencyKey($idempotencyKey ?? $smsMessage->getUuid()->toRfc4122());

        if (null !== $cycle) {
            $smsMessage->setCycle($cycle);
        }

        if (null !== $scheduledAt) {
            $smsMessage->setScheduledAt($scheduledAt);
        }

        $this->entityManager->persist($smsMessage);

        if ($flush) {
            $this->entityManager->flush();
        }

        return $smsMessage;
    }

    public function getSmsMessageByUuid(string $uuid): ?SmsMessage
    {
        /** @var ?SmsMessage $smsMessage */
        $smsMessage = $this->smsMessageRepository->findOneBy(['uuid' => $uuid]);

        return $smsMessage;
    }

    public function flush(): void
    {
        $this->entityManager->flush();
    }

    public function getSmsMessageByIdempotencyKey(string $idempotencyKey): ?SmsMessage
    {
        return $this->smsMessageRepository->findByIdempotencyKey($idempotencyKey);
    }
}
