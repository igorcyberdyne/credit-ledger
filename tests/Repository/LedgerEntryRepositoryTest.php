<?php

declare(strict_types=1);

namespace App\Tests\Repository;

use App\Dto\Command\Domain\Ledger\CorrectLedgerEntryCommand;
use App\Entity\Customer;
use App\Entity\LedgerEntry;
use App\Entity\Shop;
use App\Enum\LedgerTypeEnum;
use App\Repository\LedgerEntryRepository;
use App\Service\Domain\Ledger\Contracts\CorrectLedgerEntryServiceInterface;
use App\Service\Domain\Ledger\Contracts\UndoCorrectionServiceInterface;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\LedgerEntryFactory;
use App\Tests\Factory\ShopFactory;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Teste getOldestUnpaidDebtDate() sur une vraie base : les paiements
 * remboursent les dettes les plus anciennes en premier (FIFO).
 */
final class LedgerEntryRepositoryTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private LedgerEntryRepository $repository;
    private Shop $shop;
    private Customer $customer;

    /**
     * @throws Exception
     */
    protected function setUp(): void
    {
        self::bootKernel();

        $this->entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->getConnection()->beginTransaction();

        $this->repository = $this->entityManager->getRepository(LedgerEntry::class);

        /** @var Shop $shop */
        $shop = ShopFactory::new()->create();
        $this->shop = $shop;

        /** @var Customer $customer */
        $customer = CustomerFactory::new()->with(['shop' => $shop])->create();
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

    public function testReturnsNullWithoutEntries(): void
    {
        self::assertNull($this->repository->getOldestUnpaidDebtDate($this->customer));
    }

    public function testReturnsDateOfSingleDebt(): void
    {
        $this->entry(LedgerTypeEnum::DEBT, 1000, '2026-01-10 09:00:00');

        $this->assertOldestUnpaidDebtDate('2026-01-10 09:00:00');
    }

    public function testPartialPaymentKeepsOldestDebt(): void
    {
        $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');
        $this->entry(LedgerTypeEnum::DEBT, 5000, '2026-03-10 09:00:00');
        $this->entry(LedgerTypeEnum::PAYMENT, 9000, '2026-04-10 09:00:00');

        $this->assertOldestUnpaidDebtDate('2026-01-10 09:00:00');
    }

    public function testPaymentCoveringOldestDebtMovesToNextDebt(): void
    {
        $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');
        $this->entry(LedgerTypeEnum::DEBT, 5000, '2026-03-10 09:00:00');
        $this->entry(LedgerTypeEnum::PAYMENT, 10000, '2026-04-10 09:00:00');

        $this->assertOldestUnpaidDebtDate('2026-03-10 09:00:00');
    }

    public function testReturnsNullWhenEverythingIsPaid(): void
    {
        $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');
        $this->entry(LedgerTypeEnum::DEBT, 5000, '2026-03-10 09:00:00');
        $this->entry(LedgerTypeEnum::PAYMENT, 20000, '2026-04-10 09:00:00');

        self::assertNull($this->repository->getOldestUnpaidDebtDate($this->customer));
    }

    public function testAdvancePaymentIsAppliedToLaterDebts(): void
    {
        $this->entry(LedgerTypeEnum::PAYMENT, 5000, '2026-01-10 09:00:00');
        $this->entry(LedgerTypeEnum::DEBT, 3000, '2026-02-10 09:00:00');

        self::assertNull($this->repository->getOldestUnpaidDebtDate($this->customer));

        // Il reste 20 € d'avance : la dette de mars n'est que partiellement couverte.
        $this->entry(LedgerTypeEnum::DEBT, 4000, '2026-03-10 09:00:00');

        $this->assertOldestUnpaidDebtDate('2026-03-10 09:00:00');
    }

    public function testEntriesAreOrderedByOccurredAtNotByCreationOrder(): void
    {
        // La dette de mars est saisie avant la dette de janvier (saisie a posteriori).
        $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-03-10 09:00:00');
        $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');
        $this->entry(LedgerTypeEnum::PAYMENT, 10000, '2026-04-10 09:00:00');

        $this->assertOldestUnpaidDebtDate('2026-03-10 09:00:00');
    }

    public function testFallsBackToCreatedAtWhenOccurredAtIsMissing(): void
    {
        $entry = $this->entry(LedgerTypeEnum::DEBT, 1000, null);

        self::assertNotNull($entry->getCreatedAt());
        self::assertSame(
            $entry->getCreatedAt()->format(DATE_ATOM),
            $this->repository->getOldestUnpaidDebtDate($this->customer)?->format(DATE_ATOM),
        );
    }

    public function testCancelledDebtIsIgnored(): void
    {
        $cancelled = $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');
        $this->entry(LedgerTypeEnum::DEBT, 5000, '2026-03-10 09:00:00');

        $reversal = $cancelled->reverse();
        $reversal->setShop($this->shop);
        $this->entityManager->persist($reversal);
        $this->entityManager->flush();

        $this->assertOldestUnpaidDebtDate('2026-03-10 09:00:00');
    }

    public function testCancelledPaymentReopensOldestDebt(): void
    {
        $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');
        $payment = $this->entry(LedgerTypeEnum::PAYMENT, 10000, '2026-02-10 09:00:00');

        self::assertNull($this->repository->getOldestUnpaidDebtDate($this->customer));

        $reversal = $payment->reverse();
        $reversal->setShop($this->shop);
        $this->entityManager->persist($reversal);
        $this->entityManager->flush();

        $this->assertOldestUnpaidDebtDate('2026-01-10 09:00:00');
    }

    public function testCorrectedDebtKeepsOriginalDate(): void
    {
        $debt = $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');

        $this->correct($debt, 12000);

        $this->assertOldestUnpaidDebtDate('2026-01-10 09:00:00');
        self::assertSame(12000, $this->repository->getBalance($this->customer));
    }

    public function testUndoneCorrectionKeepsOriginalDate(): void
    {
        $debt = $this->entry(LedgerTypeEnum::DEBT, 10000, '2026-01-10 09:00:00');

        $correctionUuid = $this->correct($debt, 12000);

        /** @var UndoCorrectionServiceInterface $undoCorrectionService */
        $undoCorrectionService = self::getContainer()->get(UndoCorrectionServiceInterface::class);
        $undoCorrectionService->undo($this->shop, $correctionUuid);

        $this->assertOldestUnpaidDebtDate('2026-01-10 09:00:00');
        self::assertSame(10000, $this->repository->getBalance($this->customer));
    }

    private function entry(
        LedgerTypeEnum $type,
        int $amountInCents,
        ?string $occurredAt,
    ): LedgerEntry {
        $factory = LedgerTypeEnum::DEBT === $type
            ? LedgerEntryFactory::new()->debt()
            : LedgerEntryFactory::new()->payment();

        /** @var LedgerEntry $entry */
        $entry = $factory
            ->with([
                'shop' => $this->shop,
                'customer' => $this->customer,
                'amountInCents' => $amountInCents,
                'occurredAt' => null !== $occurredAt ? new \DateTimeImmutable($occurredAt) : null,
            ])
            ->create();

        return $entry;
    }

    /**
     * Corrige le montant d'une écriture et retourne l'UUID de la correction.
     */
    private function correct(LedgerEntry $entry, int $amountInCents): string
    {
        /** @var CorrectLedgerEntryServiceInterface $correctLedgerEntryService */
        $correctLedgerEntryService = self::getContainer()->get(CorrectLedgerEntryServiceInterface::class);

        return $correctLedgerEntryService->correct(
            $this->shop,
            $entry->getUuid()->toRfc4122(),
            new CorrectLedgerEntryCommand(
                amountInCents: $amountInCents,
                description: $entry->getDescription(),
            ),
        )->uuid;
    }

    private function assertOldestUnpaidDebtDate(string $expected): void
    {
        self::assertSame(
            (new \DateTimeImmutable($expected))->format(DATE_ATOM),
            $this->repository->getOldestUnpaidDebtDate($this->customer)?->format(DATE_ATOM),
        );
    }
}
