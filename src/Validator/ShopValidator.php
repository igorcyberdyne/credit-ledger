<?php

declare(strict_types=1);

namespace App\Validator;

use App\Dto\Command\Domain\UpdateShopCommand;
use App\Entity\Shop;
use App\Exception\Domain\ShopException;
use App\Repository\ShopRepository;
use Symfony\Component\HttpFoundation\Response;

final readonly class ShopValidator
{
    public function __construct(
        private ShopRepository $shopRepository,
    ) {
    }

    public function validate(UpdateShopCommand $dto, Shop $currentShop): void
    {
        $this->validateShopName($dto->shopName, $currentShop);
    }

    public function validateShopName(string $shopName, ?Shop $currentShop = null): void
    {
        $shopFound = $this->shopRepository->findByName($shopName);

        // currentShop null while creating shop context
        if (null === $currentShop && null === $shopFound) {
            return;
        }

        // currentShop not null while updating shop context
        if (null === $shopFound || ($currentShop && $shopFound->getId() === $currentShop->getId())) {
            return;
        }

        throw (new ShopException('Une boutique avec ce nom existe déjà.'))->setHttpStatus(Response::HTTP_CONFLICT);
    }
}
