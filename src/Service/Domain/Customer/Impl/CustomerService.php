<?php

namespace App\Service\Domain\Customer\Impl;

use App\Dto\Command\Domain\Customer\CreateCustomerCommand;
use App\Dto\Command\Domain\Customer\UpdateCustomerCommand;
use App\Dto\Response\Domain\Customer\CustomerBalanceResponse;
use App\Dto\Response\Domain\Customer\CustomerResponse;
use App\Entity\Shop;
use App\Enum\CustomerStatusEnum;
use App\Exception\Domain\Customer\CustomerNotFoundException;
use App\Mapper\CustomerMapper;
use App\Service\Domain\Customer\Contracts\CustomerBalanceServiceInterface;
use App\Service\Domain\Customer\Contracts\CustomerServiceInterface;
use App\Service\Domain\Customer\Contracts\GetCustomerServiceInterface;
use App\Tools\TaskExecutorInterface;
use App\Validator\CustomerValidator;
use Doctrine\ORM\EntityManagerInterface;

readonly class CustomerService implements CustomerServiceInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CustomerValidator $customerValidator,
        private CustomerMapper $customerMapper,
        private CustomerBalanceServiceInterface $customerBalanceService,
        private GetCustomerServiceInterface $getCustomerService,
        private TaskExecutorInterface $taskExecutor,
    ) {
    }

    public function getCustomer(Shop $shop, string $customerUuid): CustomerResponse
    {
        $customer = $this->getCustomerService->getCustomerByUuidAndShop($customerUuid, $shop);

        return $this->customerMapper->toResponse($customer, $this->customerBalanceService->getStatistics($customer));
    }

    /**
     * @throws \Throwable
     */
    public function create(Shop $shop, CreateCustomerCommand $command): CustomerResponse
    {
        return $this
            ->taskExecutor
            ->configure(
                function () use ($shop, $command) {
                    // validation
                    $this->customerValidator->validateCreate($shop, $command);

                    // Check si le client a été SoftDeleteable afin de le reactiver
                    if (!empty($command->phone)) {
                        $filters = $this->entityManager->getFilters();
                        $filters->disable('softdeleteable');

                        try {
                            $customer = $this->getCustomerService->getCustomerByPhoneAndShop($command->phone, $shop);
                            if (null === $customer->getDeletedAt()) {
                                throw new CustomerNotFoundException();
                            }

                            $customerToReactive = $this->customerMapper->mapEntityFromUpdateCustomerCommand(
                                $customer,
                                $this->customerMapper->fromCreateCustomerCommandToUpdateCustomerCommand($command),
                            );
                            $customerToReactive->reactive();

                            $this->entityManager->flush();

                            return $this->customerMapper->toResponse($customerToReactive, $this->customerBalanceService->getStatistics($customerToReactive));
                        } catch (CustomerNotFoundException) {
                        } finally {
                            $filters->enable('softdeleteable');
                        }
                    }

                    // conversion
                    $customer = $this->customerMapper->fromCreateCustomerCommand($command);

                    // création
                    $customer->setShop($shop);

                    // persist
                    $this->entityManager->persist($customer);
                    $this->entityManager->flush();

                    return $this->customerMapper->toResponse(
                        $customer,
                        new CustomerBalanceResponse(
                            balanceInCents: 0,
                            totalDebtInCents: 0,
                            totalPaidInCents: 0,
                            operations: 0,
                            lastDate: null,
                        )
                    );
                },
                __METHOD__
            )
            ->execute();
    }

    /**
     * @throws \Throwable
     */
    public function update(
        Shop $shop,
        UpdateCustomerCommand $command,
        string $customerUuid,
    ): CustomerResponse {
        return $this
            ->taskExecutor
            ->configure(
                function () use ($shop, $customerUuid, $command) {
                    // Le client doit appartenir à la boutique de l'utilisateur.
                    $customer = $this->getCustomerService->getCustomerByUuidAndShop($customerUuid, $shop);

                    $this->customerValidator->validateUpdate($customer, $command);

                    $customer = $this->customerMapper->mapEntityFromUpdateCustomerCommand($customer, $command);

                    $this->entityManager->flush();

                    return $this->customerMapper->toResponse($customer, $this->customerBalanceService->getStatistics($customer));
                },
                __METHOD__
            )
            ->execute();
    }

    public function archive(
        Shop $shop,
        string $customerUuid,
    ): void {
        // Le client doit appartenir à la boutique de l'utilisateur.
        $customer = $this->getCustomerService->getCustomerByUuidAndShop($customerUuid, $shop);

        $customer->setStatus(CustomerStatusEnum::ARCHIVED);

        $this->entityManager->flush();
    }
}
