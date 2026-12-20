<?php

namespace App\Notification\Sms\Tools;

use App\Entity\LedgerEntry;
use App\Enum\CurrencyEnum;
use App\Enum\LedgerTypeEnum;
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
     * Événementiel : annulation d'une dette ou d'un paiement.
     *
     * @param LedgerEntry $cancelledEntry l'écriture annulée (et non l'écriture d'annulation)
     */
    public function ledgerReversed(LedgerEntry $cancelledEntry): string
    {
        $customer = $cancelledEntry->getCustomer();
        $shop = $cancelledEntry->getShop();

        return sprintf(
            'Bonjour %s, %s de %s chez %s a été annulé%s. Solde actuel : %s.',
            $customer->getFirstName(),
            $this->operationLabel($cancelledEntry),
            $cancelledEntry->getAmountFormat(),
            $shop->getName(),
            LedgerTypeEnum::DEBT === $cancelledEntry->getType() ? 'e' : '',
            $this->balance($cancelledEntry),
        );
    }

    /**
     * Événementiel : correction du montant d'une dette ou d'un paiement.
     *
     * @param LedgerEntry $originalEntry l'écriture corrigée
     * @param LedgerEntry $correction    la nouvelle écriture qui la remplace
     */
    public function ledgerCorrected(LedgerEntry $originalEntry, LedgerEntry $correction): string
    {
        $customer = $originalEntry->getCustomer();
        $shop = $originalEntry->getShop();

        return sprintf(
            'Bonjour %s, %s de %s chez %s a été corrigé%s à %s. Solde actuel : %s.',
            $customer->getFirstName(),
            $this->operationLabel($originalEntry),
            $originalEntry->getAmountFormat(),
            $shop->getName(),
            LedgerTypeEnum::DEBT === $originalEntry->getType() ? 'e' : '',
            $correction->getAmountFormat(),
            $this->balance($originalEntry),
        );
    }

    /**
     * Événementiel : annulation d'une correction, l'opération d'origine est rétablie.
     *
     * @param LedgerEntry $restoredEntry l'écriture qui rétablit l'opération d'origine
     */
    public function ledgerCorrectionUndone(LedgerEntry $restoredEntry): string
    {
        $customer = $restoredEntry->getCustomer();
        $shop = $restoredEntry->getShop();

        return sprintf(
            'Bonjour %s, la correction de %s chez %s a été annulée : montant rétabli à %s. Solde actuel : %s.',
            $customer->getFirstName(),
            $this->operationLabel($restoredEntry),
            $shop->getName(),
            $restoredEntry->getAmountFormat(),
            $this->balance($restoredEntry),
        );
    }

    private function operationLabel(LedgerEntry $ledgerEntry): string
    {
        return LedgerTypeEnum::DEBT === $ledgerEntry->getType() ? 'votre dette' : 'votre paiement';
    }

    private function balance(LedgerEntry $ledgerEntry): string
    {
        return $this->money(
            $this->customerBalanceService->getBalanceInCents($ledgerEntry->getCustomer()),
            $ledgerEntry->getShop()->getCurrency(),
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
