<?php

namespace App\Repository;

use App\Entity\Customer;
use App\Entity\LedgerEntry;
use App\Entity\Shop;
use App\Enum\LedgerTypeEnum;
use App\Tools\DateFormatter;
use App\ValueObject\CustomerBalance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class LedgerEntryRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
    ) {
        parent::__construct($registry, LedgerEntry::class);
    }

    private function createCustomerQueryBuilder(Customer $customer): QueryBuilder
    {
        return $this->createQueryBuilder('l')
            ->where('l.customer = :customer')
            ->setParameter('customer', $customer);
    }

    public function getBalance(Customer $customer): int
    {
        $balance = $this->createQueryBuilder('l')
            ->select(
                'COALESCE(SUM(
                CASE
                    WHEN l.type = :debt THEN l.amountInCents
                    WHEN l.type = :payment THEN -l.amountInCents
                    ELSE 0
                END
            ), 0)'
            )
            ->where('l.customer = :customer')
            ->setParameter('customer', $customer)
            ->setParameter('debt', LedgerTypeEnum::DEBT)
            ->setParameter('payment', LedgerTypeEnum::PAYMENT)
            ->getQuery()
            ->getSingleScalarResult();

        return max(0, (int) $balance);
    }

    public function getTotalDebt(Customer $customer): int
    {
        return (int) $this->createCustomerQueryBuilder($customer)
            ->select('COALESCE(SUM(l.amountInCents), 0)')
            ->andWhere('l.type = :type')
            ->setParameter('type', LedgerTypeEnum::DEBT)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function getTotalPaid(Customer $customer): int
    {
        return (int) $this->createCustomerQueryBuilder($customer)
            ->select('COALESCE(SUM(l.amountInCents), 0)')
            ->andWhere('l.type = :type')
            ->setParameter('type', LedgerTypeEnum::PAYMENT)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countEntries(Customer $customer): int
    {
        return (int) $this->createCustomerQueryBuilder($customer)
            ->select('COUNT(l.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function getStatistics(Customer $customer): CustomerBalance
    {
        $query = $this->createQueryBuilder('l')
            ->select(
                '
                COALESCE(SUM(
                    CASE
                        WHEN l.type = :debt THEN l.amountInCents
                        WHEN l.type = :payment THEN -l.amountInCents
                        ELSE 0
                    END
                ),0) AS balance,

                COALESCE(SUM(
                    CASE
                        WHEN l.type = :debt
                        THEN l.amountInCents
                        ELSE 0
                    END
                ),0) AS totalDebt,

                COALESCE(SUM(
                    CASE
                        WHEN l.type = :payment
                        THEN l.amountInCents
                        ELSE 0
                    END
                ),0) AS totalPaid,

                COUNT(l.id) AS operations,

                MAX(l.updatedAt) as lastDate
                '
            )
            ->where('l.customer = :customer')
            ->setParameter('customer', $customer)
            ->setParameter('debt', LedgerTypeEnum::DEBT)
            ->setParameter('payment', LedgerTypeEnum::PAYMENT)
            ->getQuery();

        try {
            $result = $query->getSingleResult();
        } catch (\Throwable) {
            $result = [];
        }

        $lastDate = empty($result['lastDate']) ? null : $result['lastDate'];

        return new CustomerBalance(
            balanceInCents: max(0, (int) $result['balance']),
            totalDebtInCents: (int) $result['totalDebt'],
            totalPaidInCents: (int) $result['totalPaid'],
            operations: (int) $result['operations'],
            lastDate: DateFormatter::toApi($lastDate),
        );
    }

    public function createCustomerHistoryQueryBuilder(
        Customer $customer,
    ): QueryBuilder {
        return $this->createCustomerQueryBuilder($customer)->orderBy('l.id', 'DESC');
    }

    /**
     * @return array{
     *     entries:int,
     *     debts:int,
     *     payments:int,
     *     todayDebtInCents:int,
     *     todayPaymentsInCents:int
     * }
     */
    public function getDashboardStatistics(
        Shop $shop,
    ): array {
        $today = new \DateTimeImmutable('today');
        $query = $this->createQueryBuilder('l')
            ->select([
                'COUNT(l.id) AS entries',
                'SUM(CASE WHEN l.type = :debt THEN 1 ELSE 0 END) AS debts',
                'SUM(CASE WHEN l.type = :payment THEN 1 ELSE 0 END) AS payments',
                'COALESCE(SUM(CASE WHEN l.type = :debt AND l.occurredAt >= :today THEN l.amountInCents ELSE 0 END),0) AS todayDebtInCents',
                'COALESCE(SUM(CASE WHEN l.type = :payment AND l.occurredAt >= :today THEN l.amountInCents ELSE 0 END),0) AS todayPaymentsInCents',
            ])
            ->innerJoin('l.customer', 'c')
            ->where('c.shop = :shop')
            ->setParameter('shop', $shop)
            ->setParameter('debt', LedgerTypeEnum::DEBT)
            ->setParameter('payment', LedgerTypeEnum::PAYMENT)
            ->setParameter('today', $today)
            ->getQuery();

        try {
            $result = $query->getSingleResult();
        } catch (\Throwable) {
            $result = [];
        }

        return [
            'entries' => (int) $result['entries'],
            'debts' => (int) $result['debts'],
            'payments' => (int) $result['payments'],
            'todayDebtInCents' => (int) $result['todayDebtInCents'],
            'todayPaymentsInCents' => (int) $result['todayPaymentsInCents'],
        ];
    }

    public function getCurrentDebtCycleReferenceDate(Customer $customer): ?\DateTimeImmutable
    {
        /** @var list<LedgerEntry> $entries */
        $entries = $this->createQueryBuilder('entry')
            ->where('entry.customer = :customer')
            ->setParameter('customer', $customer)
            ->orderBy('entry.createdAt', 'ASC')
            ->addOrderBy('entry.id', 'ASC')
            ->getQuery()
            ->getResult();

        $balance = 0;
        $referenceDate = null;

        foreach ($entries as $entry) {
            $previousBalance = $balance;
            $balance += $entry->balanceImpact();

            // Début d'un nouveau cycle de dette.
            if ($previousBalance <= 0 && $balance > 0) {
                $referenceDate = $entry->getCreatedAt();
            }

            // Fin du cycle lorsque le solde revient à zéro.
            if ($previousBalance > 0 && $balance <= 0) {
                $referenceDate = null;
            }
        }

        return $referenceDate;
    }
}
