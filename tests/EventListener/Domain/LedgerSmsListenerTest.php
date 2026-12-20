<?php

declare(strict_types=1);

namespace App\Tests\EventListener\Domain;

use App\Dto\Command\Domain\Ledger\CorrectLedgerEntryCommand;
use App\Dto\Command\Domain\Ledger\ReverseLedgerEntryCommand;
use App\Entity\Customer;
use App\Entity\LedgerEntry;
use App\Entity\Shop;
use App\Entity\SmsMessage;
use App\Manager\SmsMessageManager;
use App\Notification\Sms\SmsMessageCommand;
use App\Service\Domain\Ledger\Contracts\CorrectLedgerEntryServiceInterface;
use App\Service\Domain\Ledger\Contracts\ReverseLedgerEntryServiceInterface;
use App\Service\Domain\Ledger\Contracts\UndoCorrectionServiceInterface;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\LedgerEntryFactory;
use App\Tests\Factory\ShopFactory;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * Vérifie qu'une annulation, une correction et une annulation de correction
 * envoient chacune un seul SMS au client, avec le bon contenu.
 */
final class LedgerSmsListenerTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private InMemoryTransport $transport;
    private Shop $shop;
    private Customer $customer;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        self::bootKernel();

        $container = self::getContainer();

        $this->entityManager = $container->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();

        $this->transport = $container->get('messenger.transport.async');
        $this->transport->reset();

        /** @var Shop $shop */
        $shop = ShopFactory::new()->with(['name' => 'Épicerie Test'])->create();
        $this->shop = $shop;

        /** @var Customer $customer */
        $customer = CustomerFactory::new()->with(['shop' => $shop])->create();
        $customer->setFirstname('Jean')->setPhone('+33612345678');
        $this->entityManager->flush();
        $this->customer = $customer;
    }

    /**
     * @throws Exception
     */
    protected function tearDown(): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            $this->entityManager->getConnection()->rollBack();
        }

        parent::tearDown();
    }

    public function testReversedDebtSendsSms(): void
    {
        $debt = $this->debt(1000);

        $this->reverse($debt);

        self::assertSame(
            'Bonjour Jean, votre dette de 10,00 € chez Épicerie Test a été annulée. Solde actuel : 0,00 €.',
            $this->singleQueuedSms()->getContent(),
        );
    }

    public function testReversedPaymentSendsSms(): void
    {
        $this->debt(5000);
        $payment = $this->payment(2000);

        $this->reverse($payment);

        self::assertSame(
            'Bonjour Jean, votre paiement de 20,00 € chez Épicerie Test a été annulé. Solde actuel : 50,00 €.',
            $this->singleQueuedSms()->getContent(),
        );
    }

    public function testCorrectedDebtSendsSingleSms(): void
    {
        $debt = $this->debt(1000);

        $this->correct($debt, 1500);

        // Un seul SMS : la dette créée par la correction n'envoie pas de confirmation.
        self::assertSame(
            'Bonjour Jean, votre dette de 10,00 € chez Épicerie Test a été corrigée à 15,00 €. Solde actuel : 15,00 €.',
            $this->singleQueuedSms()->getContent(),
        );
    }

    public function testDescriptionOnlyCorrectionSendsNoSms(): void
    {
        $debt = $this->debt(1000);

        $this->correct($debt, 1000, 'Nouvelle description');

        self::assertCount(0, $this->transport->get());
    }

    public function testUndoneCorrectionSendsSingleSms(): void
    {
        $debt = $this->debt(1000);
        $correctionUuid = $this->correct($debt, 1500);

        $this->transport->reset();

        /** @var UndoCorrectionServiceInterface $undoCorrectionService */
        $undoCorrectionService = self::getContainer()->get(UndoCorrectionServiceInterface::class);
        $undoCorrectionService->undo($this->shop, $correctionUuid);

        self::assertSame(
            'Bonjour Jean, la correction de votre dette chez Épicerie Test a été annulée : montant rétabli à 10,00 €. Solde actuel : 10,00 €.',
            $this->singleQueuedSms()->getContent(),
        );
    }

    public function testNoSmsWithoutPhoneNumber(): void
    {
        $this->customer->setPhone(null);
        $this->entityManager->flush();

        $debt = $this->debt(1000);

        $this->reverse($debt);

        self::assertCount(0, $this->transport->get());
    }

    private function debt(int $amountInCents): LedgerEntry
    {
        /** @var LedgerEntry $entry */
        $entry = LedgerEntryFactory::new()
            ->debt()
            ->with([
                'shop' => $this->shop,
                'customer' => $this->customer,
                'amountInCents' => $amountInCents,
            ])
            ->create();

        return $entry;
    }

    private function payment(int $amountInCents): LedgerEntry
    {
        /** @var LedgerEntry $entry */
        $entry = LedgerEntryFactory::new()
            ->payment()
            ->with([
                'shop' => $this->shop,
                'customer' => $this->customer,
                'amountInCents' => $amountInCents,
            ])
            ->create();

        return $entry;
    }

    private function reverse(LedgerEntry $entry): void
    {
        /** @var ReverseLedgerEntryServiceInterface $reverseLedgerEntryService */
        $reverseLedgerEntryService = self::getContainer()->get(ReverseLedgerEntryServiceInterface::class);

        $reverseLedgerEntryService->reverse(
            $this->shop,
            $entry->getUuid()->toRfc4122(),
            new ReverseLedgerEntryCommand(),
        );
    }

    /**
     * Corrige une écriture et retourne l'UUID de l'écriture renvoyée.
     */
    private function correct(LedgerEntry $entry, int $amountInCents, ?string $description = null): string
    {
        /** @var CorrectLedgerEntryServiceInterface $correctLedgerEntryService */
        $correctLedgerEntryService = self::getContainer()->get(CorrectLedgerEntryServiceInterface::class);

        return $correctLedgerEntryService->correct(
            $this->shop,
            $entry->getUuid()->toRfc4122(),
            new CorrectLedgerEntryCommand(
                amountInCents: $amountInCents,
                description: $description ?? $entry->getDescription(),
            ),
        )->uuid;
    }

    private function singleQueuedSms(): SmsMessage
    {
        $envelopes = $this->transport->get();
        self::assertCount(1, $envelopes);

        $command = $envelopes[0]->getMessage();
        self::assertInstanceOf(SmsMessageCommand::class, $command);

        /** @var SmsMessageManager $smsMessageManager */
        $smsMessageManager = self::getContainer()->get(SmsMessageManager::class);
        $smsMessage = $smsMessageManager->getSmsMessageByUuid($command->smsMessageId);

        self::assertNotNull($smsMessage);
        self::assertSame('+33612345678', $smsMessage->getPhoneNumber());

        return $smsMessage;
    }
}
