<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Shop;
use App\Entity\ShopSmsConfiguration;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ShopSmsConfigurationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ShopSmsConfiguration::class);
    }

    public function findByShop(Shop $shop): ?ShopSmsConfiguration
    {
        /** @var ShopSmsConfiguration $object */
        $object = $this->findOneBy(['shop' => $shop]);

        return $object;
    }

    public function findEnabledByShop(Shop $shop): ?ShopSmsConfiguration
    {
        /** @var ShopSmsConfiguration $object */
        $object = $this->findOneBy([
            'shop' => $shop,
            'enabled' => true,
        ]);

        return $object;
    }

    /**
     * @return list<ShopSmsConfiguration>
     */
    public function findAllEnabled(): array
    {
        return $this->createQueryBuilder('configuration')
            ->where('configuration.enabled = :enabled')
            ->setParameter('enabled', true)
            ->getQuery()
            ->getResult();
    }
}
