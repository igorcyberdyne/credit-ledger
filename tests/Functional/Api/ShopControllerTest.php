<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Entity\Shop;
use App\Tests\Factory\ShopFactory;
use App\Tests\Functional\AuthenticatedApiTestCase;
use Doctrine\ORM\EntityManagerInterface;

final class ShopControllerTest extends AuthenticatedApiTestCase
{
    private const string URI = '/api/shop';

    /**
     * @throws \Throwable
     */
    public function testShouldUpdateShopSuccessfully(): void
    {
        $this->wrapInRollback(function (): void {
            $this->requestAs([
                'shopName' => 'Nouvelle boutique',
                'address' => '12 rue Victor Hugo',
                'postalCode' => '69001',
                'city' => 'Lyon',
                'shopPhone' => '+33400000000',
            ]);

            $this->getEntityManager()->clear();

            $updatedShop = $this->getEntityManager()
                ->getRepository(Shop::class)
                ->find($this->shop->getId());

            self::assertNotNull($updatedShop);
            self::assertSame('Nouvelle boutique', $updatedShop->getName());
            self::assertSame('12 rue Victor Hugo', $updatedShop->getAddress());
            self::assertSame('69001', $updatedShop->getPostalCode());
            self::assertSame('Lyon', $updatedShop->getCity());
            self::assertSame('+33400000000', $updatedShop->getPhone());
        });
    }

    public function testShouldTrimInputValues(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $uniqId = uniqid();

            $this->requestAs([
                'shopName' => sprintf('  Nouvelle boutique-%s  ', $uniqId),
                'address' => '  12 rue Victor Hugo  ',
                'postalCode' => ' 69001 ',
                'city' => ' Lyon ',
                'shopPhone' => ' +33400000000 ',
            ]);

            $entityManager->clear();

            $updatedShop = $entityManager
                ->getRepository(Shop::class)
                ->find($this->shop->getId());

            self::assertSame(sprintf('Nouvelle boutique-%s', $uniqId), $updatedShop->getName());
            self::assertSame('12 rue Victor Hugo', $updatedShop->getAddress());
            self::assertSame('69001', $updatedShop->getPostalCode());
            self::assertSame('Lyon', $updatedShop->getCity());
            self::assertSame('+33400000000', $updatedShop->getPhone());
        });
    }

    /**
     * @throws \Throwable
     */
    public function testShouldReturnUnauthorizedWithoutJwt(): void
    {
        $this->patch(self::URI, $this->validPayload());

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @throws \Throwable
     */
    public function testShouldRejectInvalidPayload(): void
    {
        $this->wrapInRollback(function (): void {
            $this->requestAs([
                'shopName' => '',
                'address' => null,
                'postalCode' => null,
                'city' => null,
                'shopPhone' => null,
            ], false);

            self::assertResponseStatusCodeSame(422);
        });
    }

    public function testShouldRejectExistingShopName(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $this->shop->setName('Ma boutique');
            $entityManager->flush();

            ShopFactory::createOne([
                'name' => 'Boutique existante',
            ]);

            $this->requestAs([
                'shopName' => 'Boutique existante',
                'address' => null,
                'postalCode' => null,
                'city' => null,
                'shopPhone' => null,
            ], false);

            self::assertResponseStatusCodeSame(409);

            $this->getEntityManager()->clear();

            $unchangedShop = $this->getEntityManager()
                ->getRepository(Shop::class)
                ->find($this->shop->getId());

            self::assertSame('Ma boutique', $unchangedShop->getName());
        });
    }

    /**
     * @throws \Throwable
     */
    public function testShouldNotUpdateAnotherShop(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $this->shop->setName('Boutique A');
            $entityManager->flush();

            $shopB = ShopFactory::createOne([
                'name' => 'Boutique B',
            ]);

            $this->requestAs([
                'shopName' => 'Boutique A modifiée',
                'address' => null,
                'postalCode' => null,
                'city' => null,
                'shopPhone' => null,
            ]);

            $this->getEntityManager()->clear();

            $repository = $this->getEntityManager()->getRepository(Shop::class);

            $updatedA = $repository->find($this->shop->getId());
            $unchangedB = $repository->find($shopB->getId());

            self::assertSame('Boutique A modifiée', $updatedA->getName());
            self::assertSame('Boutique B', $unchangedB->getName());
        });
    }

    /**
     * @throws \Throwable
     * @throws \JsonException
     */
    private function requestAs(array $payload, bool $assertOk = true): void
    {
        $this->authenticatedPatch(self::URI, $payload);

        if ($assertOk) {
            $this->assertOk();
        }
    }

    private function validPayload(): array
    {
        return [
            'shopName' => 'Nouvelle boutique',
            'address' => '12 rue Victor Hugo',
            'postalCode' => '75001',
            'city' => 'Paris',
            'shopPhone' => '+33102030405',
        ];
    }
}
