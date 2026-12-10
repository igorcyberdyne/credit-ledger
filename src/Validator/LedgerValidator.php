<?php

namespace App\Validator;

use App\Dto\Command\Domain\Ledger\CreateDebtCommand;
use App\Dto\Command\Domain\Ledger\CreatePaymentCommand;
use App\Exception\Domain\Ledger\InvalidAmountException;
use App\Exception\Domain\Payment\PaymentAmountException;
use Symfony\Component\HttpFoundation\Response;

final readonly class LedgerValidator
{
    public function validateDebt(
        CreateDebtCommand $command,
    ): void {
        (new InvalidAmountException())->assertAmountIsPositive(
            $command->amountInCents
        );
    }

    public function validatePayment(
        int $customerBalanceInCents,
        CreatePaymentCommand $command,
    ): void {
        (new InvalidAmountException())->assertAmountIsPositive(
            $command->amountInCents
        );

        if ($customerBalanceInCents <= 0) {
            $exception = new PaymentAmountException('Le client ne possède aucune dette.');
            $exception->setHttpStatus(Response::HTTP_BAD_REQUEST);

            throw $exception;
        }

        if ($command->amountInCents > $customerBalanceInCents) {
            $exception = new PaymentAmountException(sprintf('Le paiement est supérieur au solde restant. B: %s, A: %s', $customerBalanceInCents, $command->amountInCents));
            $exception->setHttpStatus(Response::HTTP_BAD_REQUEST);

            throw $exception;
        }
    }
}
