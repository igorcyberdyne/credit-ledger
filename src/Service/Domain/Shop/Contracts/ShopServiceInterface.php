<?php

declare(strict_types=1);

namespace App\Service\Domain\Shop\Contracts;

use App\Dto\Command\Domain\UpdateShopCommand;
use App\Entity\Shop;
use App\Entity\User;

interface ShopServiceInterface
{
    public function update(
        UpdateShopCommand $command,
        User $connectedUser,
    ): Shop;
}
