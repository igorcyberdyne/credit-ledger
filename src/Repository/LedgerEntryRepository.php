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

    /**
     * Historique affiché dans la timeline, par ordre de saisie (le plus récent en premier).
     *
     * Les écritures techniques d'annulation sont exclues dans la requête, pour que
     * la pagination (nombre d'éléments par page, total) ne compte que les lignes
     * affichées. Les liens utilisés par la timeline sont chargés dans la même
     * requête pour éviter une requête par ligne.
     */
    public function createCustomerHistoryQueryBuilder(
        Customer $customer,
    ): QueryBuilder {
        return $this->createCustomerQueryBuilder($customer)
            ->andWhere('l.originalEntry IS NULL')
            ->leftJoin('l.reversal', 'reversal')
            ->addSelect('reversal')
            ->leftJoin('l.correctedEntry', 'correctedEntry')
            ->addSelect('correctedEntry')
            ->leftJoin('l.corrections', 'corrections')
            ->addSelect('corrections')
            ->orderBy('l.id', 'DESC');
    }

    /**
     * Dernière écriture saisie encore active (ni annulée, ni écriture d'annulation).
     *
     * C'est la seule écriture que la timeline rend modifiable.
     */
    public function findLatestActiveEntry(Customer $customer): ?LedgerEntry
    {
        /** @var ?LedgerEntry $entry */
        $entry = $this->createCustomerQueryBuilder($customer)
            ->leftJoin('l.reversal', 'reversal')
            ->addSelect('reversal')
            ->andWhere('l.originalEntry IS NULL')
            ->andWhere('reversal.id IS NULL')
            ->orderBy('l.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $entry;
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

    /**
     * Retourne la date de la plus ancienne dette encore impayée du client.
     *
     * Les paiements remboursent les dettes dans l'ordre chronologique (FIFO) :
     * la date retournée est celle de la première dette dont il reste une part due.
     * Les écritures annulées et leurs écritures d'annulation sont ignorées, car elles
     * s'équilibrent ; le résultat reste cohérent avec getBalance().
     *
     * Retourne null si le client ne doit rien.
     */
    public function getOldestUnpaidDebtDate(Customer $customer): ?\DateTimeImmutable
    {
        /** @var list<array{impact: int|string, occurredAt: ?\DateTimeInterface, createdAt: ?\DateTimeInterface}> $rows */
        $rows = $this->createQueryBuilder('entry')
            ->select(
                'CASE WHEN entry.type = :debt THEN entry.amountInCents ELSE -entry.amountInCents END AS impact',
                'entry.occurredAt AS occurredAt',
                'entry.createdAt AS createdAt',
                'COALESCE(entry.occurredAt, entry.createdAt) AS HIDDEN entryDate',
            )
            ->leftJoin('entry.reversal', 'reversal')
            ->where('entry.customer = :customer')
            ->andWhere('entry.originalEntry IS NULL')
            ->andWhere('reversal.id IS NULL')
            ->setParameter('customer', $customer)
            ->setParameter('debt', LedgerTypeEnum::DEBT)
            ->orderBy('entryDate', 'ASC')
            ->addOrderBy('entry.id', 'ASC')
            ->getQuery()
            ->getScalarResult();

        /** @var list<array{remaining: int, date: \DateTimeImmutable}> $unpaidDebts */
        $unpaidDebts = [];
        $head = 0;
        // Paiements en avance (solde créditeur), imputés sur les dettes suivantes.
        $credit = 0;

        foreach ($rows as $row) {
            $impact = (int) $row['impact'];

            if ($impact > 0) {
                $covered = min($credit, $impact);
                $credit -= $covered;

                if ($impact > $covered) {
                    $unpaidDebts[] = [
                        'remaining' => $impact - $covered,
                        'date' => $this->toDate($row['occurredAt'] ?? $row['createdAt']),
                    ];
                }

                continue;
            }

            $payment = -$impact;

            while ($payment > 0 && isset($unpaidDebts[$head])) {
                $covered = min($payment, $unpaidDebts[$head]['remaining']);
                $unpaidDebts[$head]['remaining'] -= $covered;
                $payment -= $covered;

                if (0 === $unpaidDebts[$head]['remaining']) {
                    ++$head;
                }
            }

            $credit += $payment;
        }

        return $unpaidDebts[$head]['date'] ?? null;
    }

    private function toDate(\DateTimeInterface|string|null $value): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value);
        }

        return new \DateTimeImmutable($value ?? 'now');
    }
}
