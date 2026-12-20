<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Shop;
use App\Entity\ShopSmsConfiguration;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Configuration SMS des boutiques (docs/architecture/sms.md) :
 *
 * - Le Balto : SMS activés, envoyés entre 9 h et 19 h ;
 * - Chez Nono : SMS désactivés. Les règles de relance existent, mais aucun cycle n'est créé
 *   tant que le commerçant ne les active pas.
 *
 * La plage horaire est comparée en UTC pour l'instant (voir docs/business/rules.md).
 */
final class ShopSmsConfigurationFixtures extends BaseFixtures implements DependentFixtureInterface
{
    public function load(ObjectManager $manager): void
    {
        $configurations = [
            ShopFixtures::SHOP_BALTO => [
                'enabled' => true,
                // Nom d'expéditeur SMS : 11 caractères au plus.
                'senderName' => 'LeBalto',
                'start' => '09:00',
                'end' => '19:00',
            ],
            ShopFixtures::SHOP_NONO => [
                'enabled' => false,
                'senderName' => 'ChezNono',
                'start' => '08:00',
                'end' => '20:00',
            ],
        ];

        foreach ($configurations as $shopReference => $data) {
            $configuration = (new ShopSmsConfiguration())
                ->setShop($this->getReference($shopReference, Shop::class))
                ->setEnabled($data['enabled'])
                ->setSenderName($data['senderName'])
                ->setSendingStartTime($data['start'])
                ->setSendingEndTime($data['end']);

            $manager->persist($configuration);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            ShopFixtures::class,
        ];
    }
}
