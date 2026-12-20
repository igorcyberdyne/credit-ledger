<?php

namespace App\Controller\RestApi\Domain;

use App\Controller\RestApi\ApiController;
use App\Dto\Command\Domain\Ledger\CorrectLedgerEntryCommand;
use App\Dto\Command\Domain\Ledger\CreateDebtCommand;
use App\Dto\Command\Domain\Ledger\CreatePaymentCommand;
use App\Dto\Command\Domain\Ledger\ReverseLedgerEntryCommand;
use App\Dto\Criteria\Customer\PaginationCriteria;
use App\Mapper\LedgerEntryMapper;
use App\Service\Domain\Ledger\Contracts\CorrectLedgerEntryServiceInterface;
use App\Service\Domain\Ledger\Contracts\CreateDebtServiceInterface;
use App\Service\Domain\Ledger\Contracts\CreatePaymentServiceInterface;
use App\Service\Domain\Ledger\Contracts\GetCustomerLedgerServiceInterface;
use App\Service\Domain\Ledger\Contracts\GetLedgerServiceInterface;
use App\Service\Domain\Ledger\Contracts\ReverseLedgerEntryServiceInterface;
use App\Service\Domain\Ledger\Contracts\UndoCorrectionServiceInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EMPLOYEE')]
#[Route('/ledgers', name: 'ledgers_')]
final class LedgerController extends ApiController
{
    public function __construct(
        private readonly GetLedgerServiceInterface $getLedgerService,
        private readonly GetCustomerLedgerServiceInterface $getCustomerLedgerService,
        private readonly CreateDebtServiceInterface $createDebtService,
        private readonly CreatePaymentServiceInterface $createPaymentService,
        private readonly ReverseLedgerEntryServiceInterface $reverseLedgerEntryService,
        private readonly CorrectLedgerEntryServiceInterface $correctLedgerEntryService,
    ) {
    }

    #[Route('/{uuid}', name: 'show', methods: ['GET'])]
    public function getLedger(
        string $uuid,
        LedgerEntryMapper $ledgerEntryMapper,
    ): JsonResponse {
        return $this->apiSuccess(
            $ledgerEntryMapper->toResponse(
                $this->getLedgerService->getLedgerByUuidAndShop(
                    $uuid,
                    $this->getShop(),
                )
            )
        );
    }

    #[Route('/customers/{customerUuid}/ledger', name: 'customer_ledger', methods: ['GET'])]
    public function customerLedger(
        string $customerUuid,
        #[MapQueryString]
        PaginationCriteria $pagination,
    ): JsonResponse {
        return $this->apiSuccess(
            $this->getCustomerLedgerService->get(
                $this->getShop(),
                $customerUuid,
                $pagination,
            )
        );
    }

    #[Route('/customers/{customerUuid}/debts', name: 'create_debt', methods: ['POST'])]
    public function createDebt(
        string $customerUuid,
        #[MapRequestPayload]
        CreateDebtCommand $command,
    ): JsonResponse {
        return $this->apiCreated(
            $this->createDebtService->create(
                $this->getShop(),
                $customerUuid,
                $command,
                true
            )
        );
    }

    #[Route('/customers/{customerUuid}/payments', name: 'create_payment', methods: ['POST'])]
    public function createPayment(
        string $customerUuid,
        #[MapRequestPayload]
        CreatePaymentCommand $command,
    ): JsonResponse {
        return $this->apiCreated(
            $this->createPaymentService->create(
                $this->getShop(),
                $customerUuid,
                $command,
                true
            ),
        );
    }

    #[Route('/{uuid}/reverse', name: 'reverse', methods: ['POST'])]
    public function reverse(
        string $uuid,
        #[MapRequestPayload]
        ReverseLedgerEntryCommand $command,
        UndoCorrectionServiceInterface $undoCorrectionService,
    ): JsonResponse {
        $ledgerEntry = $this->getLedgerService->getLedgerByUuidAndShop($uuid, $this->getShop());

        if (!empty($ledgerEntry->getCorrectedEntry())) {
            return $this->apiSuccess(
                $undoCorrectionService->undo(
                    $this->getShop(),
                    $ledgerEntry->getUuid()->toRfc4122(),
                )
            );
        }

        return $this->apiSuccess(
            $this->reverseLedgerEntryService->reverse(
                $this->getShop(),
                $uuid,
                $command
            )
        );
    }

    #[Route('/{uuid}/correct', name: 'correct', methods: ['POST'])]
    public function correct(
        string $uuid,
        #[MapRequestPayload]
        CorrectLedgerEntryCommand $command,
    ): JsonResponse {
        return $this->apiSuccess(
            $this->correctLedgerEntryService->correct(
                $this->getShop(),
                $uuid,
                $command,
            )
        );
    }
}
