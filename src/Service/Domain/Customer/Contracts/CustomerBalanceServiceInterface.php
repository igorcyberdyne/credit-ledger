<?php

namespace App\Service\Domain\Customer\Contracts;

use App\Dto\Response\Domain\Customer\CustomerBalanceResponse;
use App\Entity\Customer;

interface CustomerBalanceServiceInterface
{
    public function getBalanceInCents(Customer $customer): int;

    public function getStatistics(Customer $customer): CustomerBalanceResponse;
}
