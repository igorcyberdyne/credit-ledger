<?php

namespace App\DataFixtures;

use App\Entity\Shop;
use App\Enum\CurrencyEnum;
use App\Enum\ShopTypeEnum;
use Doctrine\Persistence\ObjectManager;

final class ShopFixtures extends BaseFixtures
{
    public const string SHOP_BALTO = 'shop.balto';
    public const string SHOP_NONO = 'shop.nono';

    public const string SHOP_BALTO_NAME = 'Le Balto';
    public const string SHOP_NONO_NAME = 'Chez Nono';

    public function load(ObjectManager $manager): void
    {
        $shops = [
            [
                // Bar-tabac : petites consommations quotidiennes, relances SMS actives.
                'name' => self::SHOP_BALTO_NAME,
                'address' => '12 rue Victor Hugo',
                'postalCode' => '75011',
                'city' => 'Paris',
                'phone' => '+33143570000',
                'type' => ShopTypeEnum::BUSINESS,
            ],
            [
                // Épicerie de quartier tenue par son propriétaire : courses plus importantes,
                // relances configurées mais SMS désactivés.
                'name' => self::SHOP_NONO_NAME,
                'address' => '5 avenue de la République',
                'postalCode' => '69003',
                'city' => 'Lyon',
                'phone' => '+33478600000',
                'type' => ShopTypeEnum::INDIVIDUAL,
            ],
        ];

        foreach ($shops as $index => $data) {
            $shop = (new Shop())
                ->setName($data['name'])
                ->setAddress($data['address'])
                ->setPostalCode($data['postalCode'])
                ->setCity($data['city'])
                ->setCountry('France')
                ->setPhone($data['phone'])
                ->setTimezone('Europe/Paris')
                ->setCurrency(CurrencyEnum::EURO)
                ->setType($data['type']);

            $manager->persist($shop);

            $this->addReference(
                0 === $index
                    ? self::SHOP_BALTO
                    : self::SHOP_NONO,
                $shop
            );
        }

        $manager->flush();
    }
}
