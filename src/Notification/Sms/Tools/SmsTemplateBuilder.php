<?php

namespace App\Notification\Sms\Tools;

use App\Entity\LedgerEntry;
use App\Enum\CurrencyEnum;
use App\Enum\Reminder\SmsReminderToneEnum;
use App\Service\Domain\Customer\Contracts\CustomerBalanceServiceInterface;
use App\ValueObject\Money;

final readonly class SmsTemplateBuilder
{
    public function __construct(
        private CustomerBalanceServiceInterface $customerBalanceService,
    ) {
    }

    private function money(
        int $amountInCents,
        CurrencyEnum $currencyEnum,
    ): string {
        return (new Money($amountInCents, $currencyEnum))->format();
    }

    /**
     * Événementiel : création d'une dette.
     */
    public function debtCreated(LedgerEntry $ledgerEntry): string
    {
        $customer = $ledgerEntry->getCustomer();
        $shop = $ledgerEntry->getShop();

        $balance = $this->customerBalanceService->getBalanceInCents($customer);

        return sprintf(
            'Bonjour %s, une dette de %s a été ajoutée chez %s. Solde actuel : %s. Merci !',
            $customer->getFirstName(),
            $this->money($ledgerEntry->getAmountInCents(), $shop->getCurrency()),
            $shop->getName(),
            $this->money($balance, $shop->getCurrency()),
        );
    }

    /**
     * Événementiel : paiement enregistré.
     */
    public function paymentCreated(LedgerEntry $ledgerEntry): string
    {
        $customer = $ledgerEntry->getCustomer();
        $shop = $ledgerEntry->getShop();

        $balance = $this->customerBalanceService->getBalanceInCents($customer);

        $amount = $this->money($ledgerEntry->getAmountInCents(), $shop->getCurrency());

        if ($balance <= 0) {
            return sprintf(
                'Bonjour %s, votre paiement de %s est reçu. Votre ardoise chez %s est soldée. Merci !',
                $customer->getFirstName(),
                $amount,
                $shop->getName(),
            );
        }

        return sprintf(
            'Bonjour %s, paiement de %s reçu chez %s. Solde restant : %s. Merci !',
            $customer->getFirstName(),
            $amount,
            $shop->getName(),
            $this->money($balance, $shop->getCurrency()),
        );
    }

    /**
     * Direct : rappel envoyé à la demande du commerçant.
     */
    public function directReminder(
        LedgerEntry $ledgerEntry,
        SmsReminderToneEnum $tone,
    ): string {
        $customer = $ledgerEntry->getCustomer();
        $shop = $ledgerEntry->getShop();

        $balance = $this->customerBalanceService
            ->getBalanceInCents($customer);

        $formattedBalance = $this->money(
            $balance,
            $shop->getCurrency()
        );

        return match ($tone) {
            SmsReminderToneEnum::FRIENDLY => sprintf(
                'Salut %s, petit rappel : votre ardoise chez %s est de %s. À bientôt !',
                $customer->getFirstName(),
                $shop->getName(),
                $formattedBalance,
            ),

            SmsReminderToneEnum::NEUTRAL => sprintf(
                'Bonjour %s, votre solde chez %s est de %s. Merci de penser à le régler.',
                $customer->getFirstName(),
                $shop->getName(),
                $formattedBalance,
            ),

            SmsReminderToneEnum::FIRM => sprintf(
                'Bonjour %s, votre solde de %s chez %s reste à régler. Merci de le régulariser rapidement.',
                $customer->getFirstName(),
                $formattedBalance,
                $shop->getName(),
            ),
        };
    }
}
