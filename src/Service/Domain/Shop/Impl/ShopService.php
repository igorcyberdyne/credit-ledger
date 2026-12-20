<?php

declare(strict_types=1);

namespace App\Service\Domain\Shop\Impl;

use App\Dto\Command\Domain\UpdateShopCommand;
use App\Entity\Shop;
use App\Entity\User;
use App\Service\Domain\Shop\Contracts\ShopServiceInterface;
use App\Validator\ShopValidator;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ShopService implements ShopServiceInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ShopValidator $validator,
    ) {
    }

    public function update(
        UpdateShopCommand $command,
        User $connectedUser,
    ): Shop {
        $shopToUpdate = $connectedUser->getShop();

        $this->validator->validate($command, $shopToUpdate);

        return $this->entityManager->wrapInTransaction(function () use ($shopToUpdate, $command): Shop {
            $shopToUpdate
                ->setName(trim($command->shopName))
                ->setAddress(null !== $command->address ? trim($command->address) : null)
                ->setPostalCode(null !== $command->postalCode ? trim($command->postalCode) : null)
                ->setCity(null !== $command->city ? trim($command->city) : null)
                ->setPhone(null !== $command->shopPhone ? trim($command->shopPhone) : null);

            $this->entityManager->flush();

            return $shopToUpdate;
        });
    }
}
