<?php

declare(strict_types=1);

namespace App\Manager;

use App\Entity\SmsReminderCycle;
use App\Enum\Reminder\SmsMessageStatusEnum;
use App\Notification\Sms\SmsMessageCommand;
use App\Notification\Sms\Tools\SmsReminderMessageBuilder;
use App\Repository\LedgerEntryRepository;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final readonly class SmsReminderDispatcher
{
    public function __construct(
        private SmsMessageManager $smsMessageManager,
        private SmsReminderMessageBuilder $messageBuilder,
        private LedgerEntryRepository $ledgerEntryRepository,
        private MessageBusInterface $bus,
    ) {
    }

    /**
     * @param list<SmsReminderCycle> $cycles
     *
     * @throws ExceptionInterface
     */
    public function dispatchEligibleCycles(array $cycles, \DateTimeImmutable $now): int
    {
        $dispatched = 0;

        foreach ($cycles as $cycle) {
            $customer = $cycle->getCustomer();
            $rule = $cycle->getRule();

            if (null === $customer || null === $rule) {
                continue;
            }

            $phoneNumber = trim((string) $customer->getPhone());

            if ('' === $phoneNumber) {
                continue;
            }

            // Nouvelle vérification du solde juste avant la création.
            $balanceInCents = $this->ledgerEntryRepository->getBalance($customer);

            if ($balanceInCents <= 0) {
                continue;
            }

            $occurrence = ($cycle->getSentCount() ?? 0) + 1;

            $idempotencyKey = sprintf(
                'reminder:%s:%d',
                $cycle->getUuid()->toRfc4122(),
                $occurrence,
            );

            $smsMessage = $this->smsMessageManager->getSmsMessageByIdempotencyKey($idempotencyKey);
            if (null === $smsMessage) {
                $smsMessage = $this->smsMessageManager->create(
                    phoneNumber: $phoneNumber,
                    content: $this->messageBuilder->build($cycle, $balanceInCents),
                    cycle: $cycle,
                    scheduledAt: $now,
                    idempotencyKey: $idempotencyKey,
                );
            }

            if (SmsMessageStatusEnum::PENDING !== $smsMessage->getStatus()) {
                continue;
            }

            // Le SMS est déjà enregistré en base.
            $smsCommand = new SmsMessageCommand($smsMessage->getUuid()->toRfc4122());

            $this->bus->dispatch($smsCommand);

            // Évite de reprendre cette occurrence au prochain passage.
            $cycle->setNextSendAt(null);

            $this->smsMessageManager->flush();

            ++$dispatched;
        }

        return $dispatched;
    }
}
