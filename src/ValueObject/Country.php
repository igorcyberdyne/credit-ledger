<?php

namespace App\ValueObject;

use App\Enum\CurrencyEnum;

final readonly class Country
{
    public function __construct(
        public string $name,
        public string $code,
        public CurrencyEnum $currency,
    ) {
    }
}
