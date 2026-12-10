<?php

declare(strict_types=1);

namespace App\Tests\Factory;

use App\Entity\Shop;
use App\Enum\CurrencyEnum;

final class ShopFactory extends BaseFactory
{
    public static function class(): string
    {
        return Shop::class;
    }

    protected function defaults(): array
    {
        return [
            'name' => sprintf('%s - %s', self::faker()->company(), uniqid()),
            'address' => self::faker()->address(),
            'postalCode' => self::faker()->postcode(),
            'city' => self::faker()->currencyCode(),
            'currency' => CurrencyEnum::EURO,
        ];
    }
}
