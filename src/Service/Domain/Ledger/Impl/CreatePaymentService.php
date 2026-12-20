<?php

namespace App\Service\Domain\Ledger\Impl;

use App\Dto\Command\Domain\Ledger\CreatePaymentCommand;
use App\Dto\Response\Domain\Ledger\LedgerEntryResponse;
use App\Entity\Shop;
use App\Event\Domain\PaymentCreatedEvent;
use App\Mapper\LedgerEntryMapper;
use App\Service\Domain\Customer\Contracts\CustomerBalanceServiceInterface;
use App\Service\Domain\Customer\Contracts\GetCustomerServiceInterface;
use App\Service\Domain\Ledger\Contracts\CreatePaymentServiceInterface;
use App\Validator\LedgerValidator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final readonly class CreatePaymentService implements CreatePaymentServiceInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LedgerValidator $validator,
        private LedgerEntryMapper $ledgerEntryMapper,
        private GetCustomerServiceInterface $getCustomerService,
        private CustomerBalanceServiceInterface $customerBalanceService,
        private EventDispatcherInterface $eventDispatcher,
    ) {
    }

    public function create(
        Shop $shop,
        string $customerUuid,
        CreatePaymentCommand $command,
        bool $isPurePayment = false,
    ): LedgerEntryResponse {
        $customer = $this->getCustomerService->getCustomerByUuidAndShop($customerUuid, $shop);

        $this->validator->validatePayment(
            customerBalanceInCents: $this->customerBalanceService->getBalanceInCents($customer),
            command: $command,
            currency: $shop->getCurrency()
        );

        return $this->entityManager->wrapInTransaction(
            function () use ($isPurePayment, $shop, $customer, $command): LedgerEntryResponse {
                $ledgerEntry = $this->ledgerEntryMapper->fromCreatePaymentCommand(
                    customer: $customer,
                    command: $command,
                );
                $ledgerEntry->setShop($shop);

                if (!empty($ledgerEntry->getDescription()) && str_contains(strtolower($ledgerEntry->getDescription()), 'paiement')) {
                    $ledgerEntry->setDescription(sprintf('Paiement: %s', $ledgerEntry->getDescription()));
                }

                $this->entityManager->persist($ledgerEntry);

                $this->entityManager->flush();

                if ($isPurePayment) {
                    $this->eventDispatcher->dispatch(new PaymentCreatedEvent($ledgerEntry));
                }

                return $this->ledgerEntryMapper->toResponse($ledgerEntry);
            }
        );
    }
}
