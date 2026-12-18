<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\SmsReminderCycle;
use App\Entity\SmsReminderRule;
use App\Enum\Reminder\SmsReminderCycleStatusEnum;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class SmsReminderCycleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SmsReminderCycle::class);
    }

    public function findActiveByCustomerAndRule(
        Customer $customer,
        SmsReminderRule $rule,
    ): ?SmsReminderCycle {
        return $this->createQueryBuilder('cycle')
            ->where('cycle.customer = :customer')
            ->andWhere('cycle.rule = :rule')
            ->andWhere('cycle.status = :status')
            ->setParameter('customer', $customer)
            ->setParameter('rule', $rule)
            ->setParameter('status', SmsReminderCycleStatusEnum::ACTIVE)
            ->orderBy('cycle.startedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Récupère les cycles dont le prochain envoi est arrivé à échéance.
     *
     * @return list<SmsReminderCycle>
     */
    public function findDueCycles(
        \DateTimeImmutable $now,
        int $limit = 100,
    ): array {
        return $this->createQueryBuilder('cycle')
            ->innerJoin('cycle.rule', 'rule')
            ->innerJoin('cycle.customer', 'customer')
            ->innerJoin('rule.shop', 'shop')
            ->innerJoin(
                \App\Entity\ShopSmsConfiguration::class,
                'configuration',
                'WITH',
                'configuration.shop = shop'
            )
            ->where('cycle.status = :status')
            ->andWhere('cycle.nextSendAt IS NOT NULL')
            ->andWhere('cycle.nextSendAt <= :now')
            ->andWhere('rule.enabled = :ruleEnabled')
            ->andWhere('configuration.enabled = :configurationEnabled')
            ->andWhere('customer.phone IS NOT NULL')
            ->andWhere('customer.phone != :emptyPhone')
            ->setParameter('status', SmsReminderCycleStatusEnum::ACTIVE)
            ->setParameter('now', $now)
            ->setParameter('ruleEnabled', true)
            ->setParameter('configurationEnabled', true)
            ->setParameter('emptyPhone', '')
            ->orderBy('cycle.nextSendAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<SmsReminderCycle>
     */
    public function findByCustomer(Customer $customer): array
    {
        return $this->createQueryBuilder('cycle')
            ->where('cycle.customer = :customer')
            ->setParameter('customer', $customer)
            ->orderBy('cycle.startedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<SmsReminderCycle>
     */
    public function findActiveByCustomer(Customer $customer): array
    {
        return $this->createQueryBuilder('cycle')
            ->where('cycle.customer = :customer')
            ->andWhere('cycle.status = :status')
            ->setParameter('customer', $customer)
            ->setParameter('status', SmsReminderCycleStatusEnum::ACTIVE)
            ->orderBy('cycle.startedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function countActiveByCustomer(Customer $customer): int
    {
        return (int) $this->createQueryBuilder('cycle')
            ->select('COUNT(cycle.id)')
            ->where('cycle.customer = :customer')
            ->andWhere('cycle.status = :status')
            ->setParameter('customer', $customer)
            ->setParameter('status', SmsReminderCycleStatusEnum::ACTIVE)
            ->getQuery()
            ->getSingleScalarResult();
    }
}
