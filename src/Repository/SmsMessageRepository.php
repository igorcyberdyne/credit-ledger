<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SmsMessage;
use App\Entity\SmsReminderCycle;
use App\Enum\Reminder\SmsMessageStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class SmsMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SmsMessage::class);
    }

    /**
     * Récupère les SMS en attente d'envoi.
     *
     * @return list<SmsMessage>
     */
    public function findPendingMessages(
        \DateTimeImmutable $now,
        int $limit = 100,
    ): array {
        return $this->createQueryBuilder('message')
            ->where('message.status = :status')
            ->andWhere('message.scheduledAt <= :now')
            ->setParameter('status', SmsMessageStatusEnum::PENDING)
            ->setParameter('now', $now)
            ->orderBy('message.scheduledAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<SmsMessage>
     */
    public function findByCycle(SmsReminderCycle $cycle): array
    {
        return $this->createQueryBuilder('message')
            ->where('message.cycle = :cycle')
            ->setParameter('cycle', $cycle)
            ->orderBy('message.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByIdempotencyKey(
        string $idempotencyKey,
    ): ?SmsMessage {
        /** @var SmsMessage $object */
        $object = $this->findOneBy([
            'idempotencyKey' => $idempotencyKey,
        ]);

        return $object;
    }

    public function countByCycleAndStatus(
        SmsReminderCycle $cycle,
        SmsMessageStatusEnum $status,
    ): int {
        return (int) $this->createQueryBuilder('message')
            ->select('COUNT(message.id)')
            ->where('message.cycle = :cycle')
            ->andWhere('message.status = :status')
            ->setParameter('cycle', $cycle)
            ->setParameter('status', $status)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * @return list<SmsMessage>
     */
    public function findFailedMessages(int $limit = 100): array
    {
        return $this->createQueryBuilder('message')
            ->where('message.status = :status')
            ->setParameter('status', SmsMessageStatusEnum::FAILED)
            ->orderBy('message.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findPendingOrFailedMessages(
        \DateTimeImmutable $now,
        int $limit = 100,
    ): array {
        $pendingMessages = $this->findPendingMessages($now, $limit);
        $failedMessages = $this->findFailedMessages($limit);

        return array_merge($pendingMessages, $failedMessages);
    }
}
