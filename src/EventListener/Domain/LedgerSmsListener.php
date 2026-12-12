<?php

namespace App\EventListener\Domain;

use App\Dto\Command\Sms\SmsCommand;
use App\Entity\LedgerEntry;
use App\Event\Domain\DebtCreatedEvent;
use App\Event\Domain\PaymentCreatedEvent;
use App\Notification\Sms\SendSmsMessage;
use App\Notification\Sms\Tools\SmsTemplateBuilder;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\EventDispatcher\Event;

#[AsEventListener(event: DebtCreatedEvent::class, method: 'onDebtCreated')]
#[AsEventListener(event: PaymentCreatedEvent::class, method: 'onPaymentCreated')]
final readonly class LedgerSmsListener
{
    public function __construct(
        private SmsTemplateBuilder $builder,
        private MessageBusInterface $bus,
        private LoggerInterface $logger,
    ) {
    }

    public function onDebtCreated(DebtCreatedEvent $event): void
    {
        $ledger = $event->getLedgerEntry();

        if (!$this->isValidRecipient($ledger)) {
            return;
        }

        $this->dispatch($this->builder->debtCreated($ledger), $ledger, $event);
    }

    public function onPaymentCreated(PaymentCreatedEvent $event): void
    {
        $ledger = $event->getLedgerEntry();

        if (!$this->isValidRecipient($ledger)) {
            return;
        }

        $this->dispatch($this->builder->paymentCreated($ledger), $ledger, $event);
    }

    private function isValidRecipient(LedgerEntry $ledger): bool
    {
        $customer = $ledger->getCustomer();

        if (null !== $customer && !empty($customer->getPhone())) {
            return true;
        }

        $this->logger->warning('Cannot dispatch SMS to Messenger (dev/test environment). The customer does not have a valid phone number', [
            'id' => $customer->getId(),
            'firstname' => $customer->getFirstname(),
        ]);

        return false;
    }

    private function dispatch(string $message, LedgerEntry $ledger, Event $event): void
    {
        $customer = $ledger->getCustomer();

        $this->logger->warning('Dispatch SMS to Messenger (dev/test environment)', [
            'id' => $customer->getId(),
            'firstname' => $customer->getFirstname(),
            'event' => get_class($event),
        ]);

        try {
            $command = new SmsCommand($customer->getPhone(), $message, $ledger->getUuid(), $ledger::class);

            $this->bus->dispatch(new SendSmsMessage($command));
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
