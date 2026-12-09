<?php

declare(strict_types=1);

namespace App\Validator;

use App\Dto\Command\Domain\UpdateShopCommand;
use App\Entity\Shop;
use App\Exception\Domain\ShopException;
use App\Repository\ShopRepository;

final readonly class ShopValidator
{
    public function __construct(
        private ShopRepository $shopRepository,
    ) {
    }

    public function validate(UpdateShopCommand $dto, Shop $currentShop): void
    {
        $shopFound = $this->shopRepository->findByName($dto->shopName);

        if (null === $shopFound || $shopFound->getId() === $currentShop->getId()) {
            return;
        }

        throw (new ShopException('Une boutique avec ce nom existe déjà.'))->setHttpStatus(409);
    }
}
