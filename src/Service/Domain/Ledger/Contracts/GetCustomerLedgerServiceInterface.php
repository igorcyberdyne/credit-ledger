<?php

namespace App\Service\Domain\Ledger\Contracts;

use App\Dto\Criteria\Customer\PaginationCriteria;
use App\Dto\Response\Domain\Ledger\CustomerLedgerResponse;
use App\Entity\Shop;

interface GetCustomerLedgerServiceInterface
{
    public function get(
        Shop $shop,
        string $customerUuid,
        PaginationCriteria $criteria,
    ): CustomerLedgerResponse;
}
