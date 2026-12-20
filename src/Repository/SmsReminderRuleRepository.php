<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Shop;
use App\Entity\SmsReminderRule;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class SmsReminderRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SmsReminderRule::class);
    }

    /**
     * @return list<SmsReminderRule>
     */
    public function findEnabledByShop(Shop $shop): array
    {
        return $this->createQueryBuilder('rule')
            ->where('rule.shop = :shop')
            ->andWhere('rule.enabled = :enabled')
            ->setParameter('shop', $shop)
            ->setParameter('enabled', true)
            ->orderBy('rule.daysAfterReferenceDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<SmsReminderRule>
     */
    public function findAllEnabled(): array
    {
        return $this->createQueryBuilder('rule')
            ->where('rule.enabled = :enabled')
            ->setParameter('enabled', true)
            ->orderBy('rule.shop', 'ASC')
            ->addOrderBy('rule.daysAfterReferenceDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function isEnabled(SmsReminderRule $rule): bool
    {
        return $this->createQueryBuilder('rule')
                ->select('COUNT(rule.id)')
                ->where('rule.id = :id')
                ->andWhere('rule.enabled = :enabled')
                ->setParameter('id', $rule->getId())
                ->setParameter('enabled', true)
                ->getQuery()
                ->getSingleScalarResult() > 0;
    }
}
