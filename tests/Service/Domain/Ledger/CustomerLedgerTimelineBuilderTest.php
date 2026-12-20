<?php

namespace App\Tests\Service\Domain\Ledger;

use App\Entity\Customer;
use App\Entity\LedgerEntry;
use App\Entity\Shop;
use App\Enum\CurrencyEnum;
use App\Enum\LedgerTypeEnum;
use App\Service\Domain\Ledger\CustomerLedgerTimelineBuilder;
use App\Tools\DateFormatter;
use App\ValueObject\Money;
use PHPUnit\Framework\TestCase;

class CustomerLedgerTimelineBuilderTest extends TestCase
{
    private CustomerLedgerTimelineBuilder $builder;
    private Shop $shop;

    protected function setUp(): void
    {
        $this->builder = new CustomerLedgerTimelineBuilder();
        $this->shop = new Shop();
        $this->shop->setCurrency(CurrencyEnum::EURO);
    }

    /**
     * Une dette normale est affichée.
     */
    public function testDebtIsDisplayed(): void
    {
        $entry = $this->createDebt(10000);

        $timeline = $this->builder->build([$entry]);

        self::assertCount(1, $timeline);

        self::assertSame('DEBT', $timeline[0]->type);

        self::assertSame('ACTIVE', $timeline[0]->status);

        self::assertSame((new Money(10000))->decimal(), $timeline[0]->amount);

        self::assertFalse($timeline[0]->isCorrection);
    }

    /**
     * Une écriture de reverse n'est jamais affichée.
     */
    public function testReverseEntryIsHidden(): void
    {
        $debt = $this->createDebt(10000);

        $reverse = $debt->reverse();

        $timeline = $this->builder->build([
            $debt,
            $reverse,
        ]);

        self::assertCount(1, $timeline);

        self::assertSame(
            $debt->getUuid()->toRfc4122(),
            $timeline[0]->uuid,
        );
    }

    /**
     * Une dette annulée.
     */
    public function testCancelledDebt(): void
    {
        $debt = $this->createDebt(10000);

        $debt->reverse();

        $timeline = $this->builder->build([$debt]);

        self::assertSame(
            'CANCELLED',
            $timeline[0]->status,
        );
    }

    public function testCancelledPayment(): void
    {
        $payment = $this->createPayment(3000);

        $payment->reverse();

        $timeline = $this->builder->build([$payment]);

        self::assertSame(
            'CANCELLED',
            $timeline[0]->status,
        );
    }

    public function testCorrection(): void
    {
        $original = $this->createDebt(10000);

        $corrected = $this->createDebt(12000);

        $corrected->setCorrectedEntry($original);

        $timeline = $this->builder->build([
            $original,
            $corrected,
        ]);

        self::assertTrue(
            $timeline[1]->isCorrection,
        );

        self::assertSame(
            (new Money(10000))->decimal(),
            $timeline[1]->previousAmount,
        );
    }

    public function testCancelledCannotBeReversed(): void
    {
        $entry = $this->createDebt(10000);

        $entry->reverse();

        $timeline = $this->builder->build([$entry]);

        self::assertFalse(
            $timeline[0]->canReverse,
        );
    }

    public function testCancelledCannotBeCorrected(): void
    {
        $entry = $this->createDebt(10000);

        $entry->reverse();

        $timeline = $this->builder->build([$entry]);

        self::assertFalse(
            $timeline[0]->canCorrect,
        );
    }

    public function testTimelineOrdering(): void
    {
        $debt = $this->createDebt(10000);

        $payment = $this->createPayment(5000);

        $timeline = $this->builder->build([
            $debt,
            $payment,
        ]);

        self::assertCount(2, $timeline);

        self::assertSame('DEBT', $timeline[0]->type);

        self::assertSame('PAYMENT', $timeline[1]->type);
    }

    /**
     * Seule l'écriture désignée comme modifiable expose les actions.
     */
    public function testOnlyEditableEntryCanBeModified(): void
    {
        $latest = $this->createDebt(2000);
        $older = $this->createDebt(1000);

        $timeline = $this->builder->build(
            [$latest, $older],
            $latest->getUuid()->toRfc4122(),
        );

        self::assertTrue($timeline[0]->canReverse);
        self::assertTrue($timeline[0]->canCorrect);
        self::assertTrue($timeline[0]->canCorrectAmount);

        self::assertFalse($timeline[1]->canReverse);
        self::assertFalse($timeline[1]->canCorrect);
        self::assertFalse($timeline[1]->canCorrectAmount);
    }

    /**
     * Sans écriture modifiable (ex. page sans la dernière écriture), rien n'est modifiable.
     */
    public function testNothingIsEditableWithoutEditableEntry(): void
    {
        $timeline = $this->builder->build([$this->createDebt(1000)]);

        self::assertFalse($timeline[0]->canReverse);
        self::assertFalse($timeline[0]->canCorrect);
        self::assertFalse($timeline[0]->canCorrectAmount);
    }

    /**
     * Une correction active : description et date modifiables, pas le montant.
     */
    public function testActiveCorrectionCanBeEditedButNotItsAmount(): void
    {
        [, $correction] = $this->createCorrection(10000, 12000);

        $timeline = $this->builder->build(
            [$correction],
            $correction->getUuid()->toRfc4122(),
        );

        self::assertTrue($timeline[0]->canReverse);
        self::assertTrue($timeline[0]->canCorrect);
        self::assertFalse($timeline[0]->canCorrectAmount);
        self::assertSame('Dette corrigée (100,00 € → 120,00 €)', $timeline[0]->description);
        self::assertSame('Correction', $timeline[0]->badge);
        self::assertSame('edit', $timeline[0]->icon);
    }

    /**
     * La description saisie sur une correction est affichée ; la description générée ne l'est pas.
     */
    public function testCorrectionShowsUserDescriptionOnly(): void
    {
        [, $withUserDescription] = $this->createCorrection(10000, 12000);
        $withUserDescription->setDescription('Erreur de saisie');

        [, $withGeneratedDescription] = $this->createCorrection(10000, 12000);
        $withGeneratedDescription->setDescription('Correction : 100,00 € -> 120,00 €');

        $timeline = $this->builder->build([$withUserDescription, $withGeneratedDescription]);

        self::assertSame('Dette corrigée (100,00 € → 120,00 €) : Erreur de saisie', $timeline[0]->description);
        self::assertSame('Dette corrigée (100,00 € → 120,00 €)', $timeline[1]->description);
    }

    /**
     * Une correction annulée apparaît comme annulée, pas comme une correction active.
     */
    public function testCancelledCorrectionIsShownAsCancelled(): void
    {
        [, $correction] = $this->createCorrection(10000, 12000);
        $correction->reverse();

        $timeline = $this->builder->build([$correction]);

        self::assertSame('CANCELLED', $timeline[0]->status);
        self::assertSame('Correction annulée (100,00 € → 120,00 €)', $timeline[0]->description);
        self::assertSame('Annulée', $timeline[0]->badge);
        self::assertSame('undo', $timeline[0]->icon);
        self::assertSame('grey', $timeline[0]->color);
        self::assertTrue($timeline[0]->isCorrection);
    }

    /**
     * L'écriture d'origine d'une correction est distinguée d'une annulation simple.
     */
    public function testCorrectedOriginalIsDistinguishedFromCancellation(): void
    {
        [$original] = $this->createCorrection(10000, 12000);
        $original->setDescription('Courses');

        $cancelled = $this->createDebt(5000);
        $cancelled->setDescription('Pain');
        $cancelled->reverse();

        $timeline = $this->builder->build([$original, $cancelled]);

        self::assertSame('Dette remplacée par une correction : Courses', $timeline[0]->description);
        self::assertSame('Corrigée', $timeline[0]->badge);
        self::assertSame('edit', $timeline[0]->icon);

        self::assertSame('Dette annulée : Pain', $timeline[1]->description);
        self::assertSame('Annulée', $timeline[1]->badge);
        self::assertSame('undo', $timeline[1]->icon);
    }

    /**
     * Sans date d'opération, la date de création est utilisée (pas la date de modification).
     */
    public function testFallsBackToCreatedAtWhenOccurredAtIsMissing(): void
    {
        $entry = $this->createDebt(1000);
        $entry->setOccurredAt(null);
        $entry->setCreatedAt(new \DateTimeImmutable('2026-01-10T09:00:00+00:00'));
        $entry->setUpdatedAt(new \DateTimeImmutable('2026-03-10T09:00:00+00:00'));

        $timeline = $this->builder->build([$entry]);

        self::assertSame(
            DateFormatter::toApi(new \DateTimeImmutable('2026-01-10T09:00:00+00:00')),
            $timeline[0]->occurredAt,
        );
    }

    /**
     * Crée une dette d'origine corrigée par une nouvelle dette, comme CorrectLedgerEntryService.
     *
     * @return array{LedgerEntry, LedgerEntry} [écriture d'origine, correction]
     */
    private function createCorrection(int $originalAmount, int $newAmount): array
    {
        $original = $this->createDebt($originalAmount);
        $original->reverse();

        $correction = $this->createDebt($newAmount);
        $correction->setCorrectedEntry($original);
        $original->addCorrection($correction);

        return [$original, $correction];
    }

    private function createDebt(int $amount): LedgerEntry
    {
        $customer = new Customer();
        $customer->setShop($this->shop);

        return (new LedgerEntry())
            ->setCustomer($customer)
            ->setShop($this->shop)
            ->setType(LedgerTypeEnum::DEBT)
            ->setAmountInCents($amount)
            ->setOccurredAt(new \DateTimeImmutable());
    }

    private function createPayment(int $amount): LedgerEntry
    {
        $customer = new Customer();
        $customer->setShop($this->shop);

        return (new LedgerEntry())
            ->setCustomer($customer)
            ->setShop($this->shop)
            ->setType(LedgerTypeEnum::PAYMENT)
            ->setAmountInCents($amount)
            ->setOccurredAt(new \DateTimeImmutable());
    }
}
