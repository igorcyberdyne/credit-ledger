<?php

namespace App\Validator;

use App\Dto\Command\Domain\Ledger\CreateDebtCommand;
use App\Dto\Command\Domain\Ledger\CreatePaymentCommand;
use App\Enum\CurrencyEnum;
use App\Exception\Domain\Ledger\InvalidAmountException;
use App\Exception\Domain\Payment\PaymentAmountException;
use App\ValueObject\Money;
use Symfony\Component\HttpFoundation\Response;

final readonly class LedgerValidator
{
    public function validateDebt(
        CreateDebtCommand $command,
    ): void {
        (new InvalidAmountException())->assertAmountIsPositive($command->amountInCents);
    }

    public function validatePayment(
        int $customerBalanceInCents,
        CreatePaymentCommand $command,
        ?CurrencyEnum $currency,
    ): void {
        (new InvalidAmountException())->assertAmountIsPositive($command->amountInCents);

        if ($customerBalanceInCents <= 0) {
            $exception = new PaymentAmountException('Le client ne possède aucune dette.');
            $exception->setHttpStatus(Response::HTTP_BAD_REQUEST);

            throw $exception;
        }

        if ($command->amountInCents > $customerBalanceInCents) {
            $balance = (new Money($customerBalanceInCents, $currency))->format();
            $amount = (new Money($command->amountInCents, $currency))->format();
            $exception = new PaymentAmountException(sprintf('Le paiement (%s) est supérieur au solde restant (%s)', $amount, $balance));
            $exception->setHttpStatus(Response::HTTP_BAD_REQUEST);

            throw $exception;
        }
    }
}
