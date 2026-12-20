<?php

declare(strict_types=1);

namespace App\Tests\Service\Domain\Shop\Impl;

use App\Dto\Command\Domain\UpdateShopCommand;
use App\Entity\Shop;
use App\Entity\User;
use App\Exception\Domain\ShopException;
use App\Repository\ShopRepository;
use App\Service\Domain\Shop\Impl\ShopService;
use App\Tests\Tools\BasicTestCase;
use App\Validator\ShopValidator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;

final class ShopServiceTest extends BasicTestCase
{
    private EntityManagerInterface&MockObject $entityManager;
    private ShopRepository&MockObject $shopRepository;

    private ShopService $service;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->shopRepository = $this->createMock(ShopRepository::class);

        $validator = new ShopValidator($this->shopRepository);

        $this->service = new ShopService(
            $this->entityManager,
            $validator,
        );
    }

    public function testShouldUpdateShopSuccessfully(): void
    {
        $shop = $this->createShop();
        $user = $this->createUserWithShop($shop);

        $command = new UpdateShopCommand(
            shopName: 'Nouvelle boutique',
            address: '12 rue Victor Hugo',
            postalCode: '75001',
            city: 'Paris',
            shopPhone: '+33102030405',
        );

        $this->shopRepository
            ->expects(self::once())
            ->method('findByName')
            ->with('Nouvelle boutique')
            ->willReturn(null);

        $this->entityManager
            ->expects(self::once())
            ->method('wrapInTransaction')
            ->willReturnCallback(
                static fn (callable $callback) => $callback()
            );

        $this->entityManager
            ->expects(self::once())
            ->method('flush');

        $result = $this->service->update($command, $user);

        self::assertSame($shop, $result);
        self::assertSame('Nouvelle boutique', $shop->getName());
        self::assertSame('12 rue Victor Hugo', $shop->getAddress());
        self::assertSame('75001', $shop->getPostalCode());
        self::assertSame('Paris', $shop->getCity());
        self::assertSame('+33102030405', $shop->getPhone());
    }

    public function testShouldTrimShopFields(): void
    {
        $shop = $this->createShop();
        $user = $this->createUserWithShop($shop);

        $command = new UpdateShopCommand(
            shopName: '  Nouvelle boutique  ',
            address: '  12 rue Victor Hugo  ',
            postalCode: ' 75001 ',
            city: ' Paris ',
            shopPhone: ' +33102030405 ',
        );

        $this->shopRepository
            ->method('findByName')
            ->willReturn(null);

        $this->entityManager
            ->method('wrapInTransaction')
            ->willReturnCallback(
                static fn (callable $callback) => $callback()
            );

        $result = $this->service->update($command, $user);

        self::assertSame('Nouvelle boutique', $result->getName());
        self::assertSame('12 rue Victor Hugo', $result->getAddress());
        self::assertSame('75001', $result->getPostalCode());
        self::assertSame('Paris', $result->getCity());
        self::assertSame('+33102030405', $result->getPhone());
    }

    public function testShouldPreserveNullOptionalFields(): void
    {
        $shop = $this->createShop();
        $user = $this->createUserWithShop($shop);

        $command = new UpdateShopCommand(
            shopName: 'Nouvelle boutique',
            address: null,
            postalCode: null,
            city: null,
            shopPhone: null,
        );

        $this->shopRepository
            ->method('findByName')
            ->willReturn(null);

        $this->entityManager
            ->method('wrapInTransaction')
            ->willReturnCallback(
                static fn (callable $callback) => $callback()
            );

        $result = $this->service->update($command, $user);

        self::assertNull($result->getAddress());
        self::assertNull($result->getPostalCode());
        self::assertNull($result->getCity());
        self::assertNull($result->getPhone());
    }

    public function testShouldRejectExistingShopName(): void
    {
        // GIVEN
        $existingShop = $this->createMock(Shop::class);
        $existingShop->expects(self::once())->method('getId')->willReturn(1);
        $this->shopRepository
            ->expects(self::once())
            ->method('findByName')
            ->with('Boutique existante')
            ->willReturn($existingShop);

        $command = new UpdateShopCommand(
            shopName: 'Boutique existante',
            address: null,
            postalCode: null,
            city: null,
            shopPhone: null,
        );

        $currentShop = $this->createMock(Shop::class);
        $currentShop->expects(self::once())->method('getId')->willReturn(2);
        $user = $this->createUserWithShop($currentShop);

        $this->entityManager
            ->expects(self::never())
            ->method('wrapInTransaction');

        try {
            $this->service->update($command, $user);
            self::fail('Une ShopException était attendue.');
        } catch (ShopException $exception) {
            self::assertSame(
                'Une boutique avec ce nom existe déjà.',
                $exception->getMessage()
            );
        }
    }

    public function testShouldNotUpdateShopWhenValidationFails(): void
    {
        $existingShop = $this->createMock(Shop::class);
        $existingShop->expects(self::once())->method('getId')->willReturn(1);
        $existingShop->method('getName')->willReturn('Ma boutique');
        $user = $this->createUserWithShop($existingShop);

        $command = new UpdateShopCommand(
            shopName: 'Boutique existante',
            address: null,
            postalCode: null,
            city: null,
            shopPhone: null,
        );

        $this->shopRepository
            ->method('findByName')
            ->willReturn($this->createShop());

        $this->entityManager
            ->expects(self::never())
            ->method('flush');

        try {
            $this->service->update($command, $user);
            self::fail('Une ShopException était attendue.');
        } catch (ShopException) {
            self::assertSame('Ma boutique', $existingShop->getName());
        }
    }

    private function createShop(): Shop
    {
        return (new Shop())
            ->setName('Ma boutique')
            ->setAddress('Ancienne adresse')
            ->setPostalCode('75000')
            ->setCity('Ancienne ville')
            ->setPhone('0102030405');
    }

    private function createUserWithShop(Shop $shop): User
    {
        $user = new User();
        $user->setShop($shop);

        return $user;
    }
}
