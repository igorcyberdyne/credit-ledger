<?php

namespace App\EventListener\Domain;

use App\Entity\LedgerEntry;
use App\Entity\SmsMessage;
use App\Event\Domain\DebtCreatedEvent;
use App\Event\Domain\LedgerCorrectedEvent;
use App\Event\Domain\LedgerCorrectionUndoneEvent;
use App\Event\Domain\LedgerReversedEvent;
use App\Event\Domain\PaymentCreatedEvent;
use App\Manager\SmsMessageManager;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\Tools\SmsTemplateBuilder;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * The listener class create events SMS.
 */
#[AsEventListener(event: DebtCreatedEvent::class, method: 'onDebtCreated')]
#[AsEventListener(event: PaymentCreatedEvent::class, method: 'onPaymentCreated')]
#[AsEventListener(event: LedgerReversedEvent::class, method: 'onLedgerReversed')]
#[AsEventListener(event: LedgerCorrectedEvent::class, method: 'onLedgerCorrected')]
#[AsEventListener(event: LedgerCorrectionUndoneEvent::class, method: 'onLedgerCorrectionUndone')]
final readonly class LedgerSmsListener
{
    public function __construct(
        private SmsTemplateBuilder $builder,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
        private SmsMessageManager $smsMessageManager,
    ) {
    }

    public function onDebtCreated(DebtCreatedEvent $event): void
    {
        $ledger = $event->getLedgerEntry();

        if (!$this->isValidRecipient($ledger)) {
            return;
        }

        $smsMessage = $this->smsMessageManager->create(
            $ledger->getCustomer()->getPhone(),
            $this->builder->debtCreated($ledger)
        );

        $this->dispatch($smsMessage, $ledger, $event);
    }

    public function onPaymentCreated(PaymentCreatedEvent $event): void
    {
        $ledger = $event->getLedgerEntry();

        if (!$this->isValidRecipient($ledger)) {
            return;
        }

        $smsMessage = $this->smsMessageManager->create(
            $ledger->getCustomer()->getPhone(),
            $this->builder->paymentCreated($ledger)
        );

        $this->dispatch($smsMessage, $ledger, $event);
    }

    /**
     * L'événement porte l'écriture annulée.
     */
    public function onLedgerReversed(LedgerReversedEvent $event): void
    {
        $ledger = $event->getLedgerEntry();

        if (!$this->isValidRecipient($ledger)) {
            return;
        }

        $smsMessage = $this->smsMessageManager->create(
            $ledger->getCustomer()->getPhone(),
            $this->builder->ledgerReversed($ledger)
        );

        $this->dispatch($smsMessage, $ledger, $event);
    }

    /**
     * L'événement porte l'écriture d'origine ; la nouvelle écriture est sa correction.
     */
    public function onLedgerCorrected(LedgerCorrectedEvent $event): void
    {
        $ledger = $event->getLedgerEntry();

        if (!$this->isValidRecipient($ledger)) {
            return;
        }

        $correction = $ledger->getCorrections()->last();

        if (!$correction instanceof LedgerEntry) {
            $this->logger->warning('Cannot dispatch SMS: the corrected entry has no correction.', [
                'ledgerEntryId' => $ledger->getId(),
            ]);

            return;
        }

        $smsMessage = $this->smsMessageManager->create(
            $ledger->getCustomer()->getPhone(),
            $this->builder->ledgerCorrected($ledger, $correction)
        );

        $this->dispatch($smsMessage, $ledger, $event);
    }

    /**
     * L'événement porte l'écriture qui rétablit l'opération d'origine.
     */
    public function onLedgerCorrectionUndone(LedgerCorrectionUndoneEvent $event): void
    {
        $ledger = $event->getLedgerEntry();

        if (!$this->isValidRecipient($ledger)) {
            return;
        }

        $smsMessage = $this->smsMessageManager->create(
            $ledger->getCustomer()->getPhone(),
            $this->builder->ledgerCorrectionUndone($ledger)
        );

        $this->dispatch($smsMessage, $ledger, $event);
    }

    private function isValidRecipient(LedgerEntry $ledger): bool
    {
        $customer = $ledger->getCustomer();

        if (null !== $customer && !empty($customer->getPhone())) {
            return true;
        }

        $this->logger->warning(
            'Cannot dispatch SMS: customer or phone number is missing.',
            [
                'ledgerEntryId' => $ledger->getId(),
                'customerId' => $customer?->getId(),
            ]
        );

        return false;
    }

    private function dispatch(SmsMessage $smsMessage, LedgerEntry $ledger, Event $event): void
    {
        $customer = $ledger->getCustomer();

        $this->logger->warning('Dispatch SMS to Messenger (dev/test environment)', [
            'id' => $customer->getId(),
            'firstname' => $customer->getFirstname(),
            'event' => get_class($event),
        ]);

        try {
            $this->bus->dispatch(new SmsMessageCommand($smsMessage->getUuid()->toRfc4122()));
        } catch (\Throwable $exception) {
            $this->logger->emergency(
                sprintf(
                    'Cannot dispatch SMS to Messenger (dev/test environment). %s',
                    $exception->getMessage()
                ),
                $exception->getTrace()
            );
        }
    }
}
