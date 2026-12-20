<?php

declare(strict_types=1);

namespace App\Tests\Functional\Api;

use App\Dto\Response\Infra\ApiResponse;
use App\Entity\Customer;
use App\Entity\LedgerEntry;
use App\Entity\Shop;
use App\Enum\LedgerTypeEnum;
use App\Enum\PaymentMethodEnum;
use App\Exception\Domain\Ledger\LedgerEntryIsNotACorrectionException;
use App\Repository\CustomerRepository;
use App\Repository\LedgerEntryRepository;
use App\Service\Domain\Customer\Contracts\CustomerBalanceServiceInterface;
use App\Service\Domain\Ledger\Contracts\UndoCorrectionServiceInterface;
use App\Tests\Factory\CustomerFactory;
use App\Tests\Factory\LedgerEntryFactory;
use App\Tests\Factory\ShopFactory;
use App\Tests\Functional\AuthenticatedApiTestCase;
use App\ValueObject\Money;
use Doctrine\ORM\EntityManagerInterface;

final class LedgerControllerTest extends AuthenticatedApiTestCase
{
    private CustomerRepository $customerRepository;
    private LedgerEntryRepository $ledgerRepository;
    private CustomerBalanceServiceInterface $customerBalanceService;

    private function findLedgerEntry(string $uuid, ?Shop $shop = null): LedgerEntry
    {
        /* @var LedgerEntry $entry */
        if (null === $shop) {
            $entry = $this->ledgerRepository->findOneBy(['uuid' => $uuid]);
        } else {
            $entry = $this->ledgerRepository->findOneBy(['uuid' => $uuid, 'shop' => $shop]);
        }

        return $entry;
    }

    private function createCustomer(?Shop $shop = null): Customer
    {
        /** @var Customer $customer */
        $customer = CustomerFactory::new()
            ->with([
                'shop' => $shop ?? $this->shop,
            ])
            ->create();

        return $customer;
    }

    /**
     * @throws \Throwable
     */
    private function createDebt(
        Customer $customer,
        int $amountInCents,
        bool $returnLedgerEntry = false,
        ?callable $callback = null,
    ): array|LedgerEntry|null {
        $json = $this->authenticatedPost(
            sprintf(
                '/api/ledgers/customers/%s/debts',
                $customer->getUuid()->toRfc4122(),
            ),
            [
                'amountInCents' => $amountInCents,
                'description' => 'Courses alimentaires',
                'occurredAt' => '2026-07-13T10:00:00+00:00',
            ],
        );
        if ($callback) {
            $callback($json);
        } else {
            $this->assertCreated();
        }

        $uuid = $json->apiSuccessResponse->data['uuid'] ?? null;

        if ($returnLedgerEntry && $uuid) {
            return $this->findLedgerEntry($uuid);
        }

        return $json->apiSuccessResponse->data ?? null;
    }

    /**
     * @throws \Throwable
     */
    private function createPayment(
        Customer $customer,
        int $amountInCents,
        bool $returnLedgerEntry = false,
        ?callable $callback = null,
    ): array|LedgerEntry|null {
        $json = $this->authenticatedPost(
            sprintf(
                '/api/ledgers/customers/%s/payments',
                $customer->getUuid()->toRfc4122(),
            ),
            $params ??
            [
                'amountInCents' => $amountInCents,
                'paymentMethod' => 'CASH',
                'description' => 'Paiement comptant',
                'occurredAt' => '2026-07-13T10:00:00+00:00',
            ],
        );
        if ($callback) {
            $callback($json);
        } else {
            $this->assertCreated();
        }

        $uuid = $json->apiSuccessResponse->data['uuid'] ?? null;
        if ($returnLedgerEntry && $uuid) {
            return $this->findLedgerEntry($uuid);
        }

        return $json->apiSuccessResponse->data ?? null;
    }

    /**
     * @throws \Throwable
     */
    private function reverseLedgerEntry(
        string $ledgerUuid,
        ?callable $callback = null,
    ): ?array {
        $json = $this->authenticatedPost(
            sprintf(
                '/api/ledgers/%s/reverse',
                $ledgerUuid,
            ),
        );

        if (null !== $callback) {
            $return = $callback($json);

            return $return ?? null;
        }
        $this->assertOk();

        return $json->apiSuccessResponse->data;
    }

    /**
     * @throws \Throwable
     */
    private function correctLedgerEntry(
        string $ledgerUuid,
        array $payload,
        ?callable $callback = null,
    ): mixed {
        $response = $this->authenticatedPost(
            sprintf(
                '/api/ledgers/%s/correct',
                $ledgerUuid,
            ),
            $payload,
        );

        if (null !== $callback) {
            $return = $callback($response);

            return $return ?? null;
        }

        return $response;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->customerRepository = $this->getEntityManager()->getRepository(Customer::class);
        $this->ledgerRepository = $this->getEntityManager()->getRepository(LedgerEntry::class);
        $this->customerBalanceService = $this->getService(CustomerBalanceServiceInterface::class);
    }

    /**
     * @throws \Throwable
     */
    public function testGetLedger(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            /** @var LedgerEntry $entry */
            $entry = LedgerEntryFactory::new()
                ->debt()
                ->with([
                    'shop' => $this->shop,
                    'customer' => $customer,
                    'amountInCents' => 1590,
                    'description' => 'Description',
                    'occurredAt' => new \DateTimeImmutable('2026-07-13T12:14:30'),
                ])
                ->create();

            $response = $this->authenticatedGet(
                sprintf('/api/ledgers/%s', $entry->getUuid()->toRfc4122())
            );

            $this->assertOk();

            $this->assertEquals(
                [
                    'uuid' => $response->apiSuccessResponse->data['uuid'],
                    'type' => 'DEBT',
                    'description' => 'Description',
                    'amount' => '15.90',
                    'occurredAt' => '2026-07-13T12:14:30+00:00',
                ],
                $response->apiSuccessResponse->data
            );
        });
    }

    /**
     * @throws \Throwable
     */
    public function testLedgerNotFound(): void
    {
        $this->authenticatedGet(
            '/api/ledgers/01999999-9999-7999-9999-999999999999'
        );

        $this->assertNotFound();
    }

    /**
     * @throws \Throwable
     */
    public function testCannotGetLedgerForAnotherShop(): void
    {
        $this->wrapInRollback(function (): void {
            $otherShop = ShopFactory::new()->create();

            $customer = $this->createCustomer($otherShop);

            /** @var LedgerEntry $entry */
            $entry = LedgerEntryFactory::new()
                ->debt()
                ->with([
                    'shop' => $otherShop,
                    'customer' => $customer,
                    'amountInCents' => 1200,
                ])
                ->create();

            $this->authenticatedGet(
                sprintf('/api/ledgers/%s', $entry->getUuid()->toRfc4122())
            );

            $this->assertNotFound();
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCannotCreateDebtForAnotherShopCustomer(): void
    {
        $this->wrapInRollback(function (): void {
            $otherShop = ShopFactory::new()
                ->create();

            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $otherShop,
                ])
                ->create();

            $this->createDebt(
                $customer,
                1000,
                true,
                function (): void {
                    $this->assertNotFound();
                }
            );
        });
    }

    public function testCustomerNotFound(): void
    {
        $this->authenticatedGet(
            '/api/ledgers/customers/0197b85c-1f1d-7f41-a111-aaaaaaaaaaaa/ledger'
        );

        $this->assertNotFound();
    }

    public function testGetCustomerLedger(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $this->shop,
                ])
                ->create();

            LedgerEntryFactory::new()
                ->debt()
                ->with([
                    'shop' => $this->shop,
                    'customer' => $customer,
                    'amountInCents' => 1000,
                ])
                ->create();

            LedgerEntryFactory::new()
                ->payment()
                ->with([
                    'shop' => $this->shop,
                    'customer' => $customer,
                    'amountInCents' => 300,
                    'paymentMethod' => PaymentMethodEnum::CASH,
                ])
                ->create();

            $json = $this->authenticatedGet(
                sprintf(
                    '/api/ledgers/customers/%s/ledger',
                    $customer->getUuid(),
                )
            )->apiSuccessResponse->data;

            $this->assertOk();

            self::assertArrayHasKey('entries', $json);
            self::assertCount(2, $json['entries']);
        });
    }

    public function testGetCustomerLedgerWithPagination(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $this->shop,
                ])
                ->create();

            LedgerEntryFactory::new()
                ->debt()
                ->createManyEntities(
                    25,
                    [
                        'shop' => $this->shop,
                        'customer' => $customer,
                    ]);

            $json = $this->authenticatedGet(
                sprintf(
                    '/api/ledgers/customers/%s/ledger?page=2&limit=10',
                    $customer->getUuid(),
                )
            )->apiSuccessResponse->data;

            $this->assertOk();

            self::assertCount(
                10,
                $json['entries'],
            );

            self::assertSame(
                25,
                $json['pagination']['total'],
            );

            self::assertSame(
                2,
                $json['pagination']['page'],
            );
        });
    }

    /**
     * Les écritures techniques d'annulation ne sont ni affichées ni comptées,
     * et toute écriture active est modifiable, quelle que soit sa page.
     *
     * @throws \Throwable
     */
    public function testCustomerLedgerHidesReversalsAndEveryActiveEntryIsEditable(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $oldest = $this->createDebt($customer, 1000, true);
            $latestActive = $this->createDebt($customer, 2000, true);
            $cancelled = $this->createDebt($customer, 3000, true);

            // Crée une 4e écriture, technique, qui ne doit pas apparaître.
            $this->reverseLedgerEntry($cancelled->getUuid()->toRfc4122());

            $page1 = $this->authenticatedGet(
                sprintf('/api/ledgers/customers/%s/ledger?page=1&limit=2', $customer->getUuid())
            )->apiSuccessResponse->data;
            $this->assertOk();

            self::assertSame(3, $page1['pagination']['total']);
            self::assertSame(2, $page1['pagination']['pages']);
            self::assertCount(2, $page1['entries']);

            // Ordre de saisie : la dette annulée est la plus récente.
            self::assertSame($cancelled->getUuid()->toRfc4122(), $page1['entries'][0]['uuid']);
            self::assertSame('CANCELLED', $page1['entries'][0]['status']);
            self::assertFalse($page1['entries'][0]['canReverse']);
            self::assertFalse($page1['entries'][0]['canCorrect']);

            self::assertSame($latestActive->getUuid()->toRfc4122(), $page1['entries'][1]['uuid']);
            self::assertTrue($page1['entries'][1]['canReverse']);
            self::assertTrue($page1['entries'][1]['canCorrect']);
            self::assertTrue($page1['entries'][1]['canCorrectAmount']);

            $page2 = $this->authenticatedGet(
                sprintf('/api/ledgers/customers/%s/ledger?page=2&limit=2', $customer->getUuid())
            )->apiSuccessResponse->data;
            $this->assertOk();

            self::assertCount(1, $page2['entries']);
            self::assertSame($oldest->getUuid()->toRfc4122(), $page2['entries'][0]['uuid']);
            // L'écriture la plus ancienne reste modifiable.
            self::assertTrue($page2['entries'][0]['canReverse']);
            self::assertTrue($page2['entries'][0]['canCorrect']);
            self::assertTrue($page2['entries'][0]['canCorrectAmount']);
        });
    }

    // ---------------------------------
    // DEBT
    // ---------------------------------

    /**
     * @throws \Throwable
     */
    public function testCreateDebt(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $this->shop,
                ])
                ->create();

            $json = $this->createDebt($customer, 2500);

            self::assertSame(
                (new Money(2500))->decimal(),
                $json['amount'],
            );
            self::assertSame(
                '25.00',
                $json['amount'],
            );

            self::assertSame(
                'DEBT',
                $json['type'],
            );

            self::assertSame(
                'Courses alimentaires',
                $json['description'],
            );
        });
    }

    // ---------------------------------
    // PAYMENT
    // ---------------------------------

    /**
     * @throws \Throwable
     */
    public function testCreatePayment(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $this->shop,
                ])
                ->create();

            $this->createDebt($customer, 5000);

            $json = $this->createPayment($customer, 2000);

            self::assertSame(
                'PAYMENT',
                $json['type'],
            );

            self::assertSame(
                '20.00',
                $json['amount'],
            );

            self::assertSame(
                'CASH',
                $json['paymentMethod'],
            );
        });
    }

    // ---------------------------------
    // REVERSE
    // ---------------------------------

    /**
     * @throws \Throwable
     */
    public function testReverseDebt(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $this->shop,
                ])
                ->create();

            $json = $this->authenticatedPost(
                sprintf(
                    '/api/ledgers/customers/%s/debts',
                    $customer->getUuid(),
                ),
                [
                    'amountInCents' => 1500,
                    'description' => 'Courses alimentaires',
                    'occurredAt' => '2026-07-13T10:00:00+00:00',
                ],
            )->apiSuccessResponse->data;
            $this->assertCreated();

            $entry = $this->findLedgerEntry($json['uuid'], $this->shop);
            $response = $this->authenticatedPost(
                sprintf(
                    '/api/ledgers/%s/reverse',
                    $entry->getUuid()->toRfc4122(),
                ),
            )->apiSuccessResponse->data;
            $this->assertOk();

            self::assertSame(
                'PAYMENT',
                $response['type'],
            );

            self::assertSame(
                '15.00',
                $response['amount'],
            );

            // ---------------------------------
            // Vérification en base
            // ---------------------------------

            $entityManager->clear();

            /** @var ?LedgerEntry $original */
            $original = $this->ledgerRepository
                ->findOneBy(
                    ['uuid' => $entry->getUuid()->toRfc4122()],
                );

            self::assertNotNull($original);

            self::assertSame(
                $entry->getUuid()->toRfc4122(),
                $original->getUuid()->toRfc4122(),
            );

            self::assertTrue(
                $original->isCancelled(),
            );

            $reversal = $original->getReversal();
            self::assertNotNull(
                $reversal,
            );
            self::assertSame(
                $reversal->getUuid()->toRfc4122(),
                $response['uuid'],
            );

            self::assertEquals(
                LedgerTypeEnum::PAYMENT,
                $reversal->getType(),
            );

            // ---------------------------------
            // Balance client
            // ---------------------------------
            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());

            self::assertSame(
                0,
                $this->customerBalanceService->getBalanceInCents($customer),
            );
        });
    }

    /**
     * @throws \Throwable
     */
    public function testReversePayment(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            /** @var Customer $customer */
            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $this->shop,
                ])
                ->create();

            $this->createDebt($customer, 500);
            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());
            self::assertSame(
                500,
                $this->customerBalanceService->getBalanceInCents($customer),
            );

            $entry = $this->createPayment($customer, 500, true);

            // Reverse payment
            $response = $this->reverseLedgerEntry($entry->getUuid()->toRfc4122());

            self::assertSame(
                'DEBT',
                $response['type'],
            );

            // ---------------------------------
            // Vérification en base
            // ---------------------------------

            $entityManager->clear();

            /** @var ?LedgerEntry $payment */
            $payment = $this
                ->ledgerRepository
                ->findOneBy([
                    'uuid' => $entry->getUuid()->toRfc4122(),
                ])
            ;

            self::assertTrue($payment->isCancelled());
            self::assertNotNull($payment->getReversal());

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());
            self::assertSame(
                500,
                $this->customerBalanceService->getBalanceInCents($customer),
            );
        });
    }

    public function testCannotReverseAlreadyReversedEntry(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt(
                $customer,
                1000,
                returnLedgerEntry: true
            );

            $this->reverseLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                function (): void {
                    $this->assertOk();
                }
            );

            // ---------------------------------
            // deuxième reverse
            // ---------------------------------

            $this->reverseLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                function (): void {
                    $this->assertConflict();
                }
            );

            // ---------------------------------
            // Une seule reversal
            // ---------------------------------

            $entityManager->clear();

            $entry = $this->findLedgerEntry($entry->getUuid()->toRfc4122());

            self::assertNotNull($entry->getReversal());

            self::assertNull($entry->getReversal()->getReversal());
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCannotCreateDebtOrPaymentToAnotherShop(): void
    {
        $this->wrapInRollback(function (): void {
            $otherShop = ShopFactory::new()->create();

            $customer = $this->createCustomer($otherShop);

            $this->createDebt(
                $customer,
                1200,
                callback: function (): void {
                    $this->assertNotFound();
                }
            );

            $this->createPayment(
                $customer,
                1200,
                callback: function (): void {
                    $this->assertNotFound();
                }
            );
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCannotReverseAnotherShopEntry(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $otherShop = ShopFactory::new()->create();

            $customer = $this->createCustomer($otherShop);

            /** @var LedgerEntry $entry */
            $entry = LedgerEntryFactory::new()
                ->debt()
                ->with([
                    'shop' => $otherShop,
                    'customer' => $customer,
                    'amountInCents' => 1200,
                ])
                ->create();

            // The shop request in this request is related to the user connected by token. The user for $this->shop
            $this->reverseLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                function (): void {
                    $this->assertNotFound();
                }
            );

            $entityManager->clear();

            $entry = $this->findLedgerEntry($entry->getUuid()->toRfc4122());

            self::assertFalse($entry->isCancelled());

            self::assertNull($entry->getReversal());
        });
    }

    // ---------------------------------
    // CORRECT
    // ---------------------------------

    public function testCorrectDebt(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt(
                $customer,
                1000,
                true,
                function (): void {
                    $this->assertCreated();
                }
            );

            $response = $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                [
                    'amountInCents' => 1800,
                    'paymentMethod' => 'CASH',
                ],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            self::assertSame(
                'DEBT',
                $response['type'],
            );

            self::assertSame(
                '18.00',
                $response['amount'],
            );

            $entityManager->clear();

            $original = $this->findLedgerEntry($entry->getUuid()->toRfc4122());

            self::assertTrue($original->isCancelled());

            self::assertNotNull($original->getReversal());

            $correctedEntry = $this->findLedgerEntry($response['uuid'])->getCorrectedEntry();
            self::assertNotNull($correctedEntry);
            self::assertEquals($correctedEntry->getAmountInCents(), $original->getAmountInCents());

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());

            self::assertSame(
                1800,
                $this->customerBalanceService->getBalanceInCents($customer),
            );

            self::assertCount(
                3,
                $customer->getLedgerEntries()
            );
        });
    }

    public function testCorrectPayment(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $customer = $this->createCustomer();

            $this->createDebt(
                $customer,
                2000,
                true
            );

            $payment = $this->createPayment(
                $customer,
                500,
                true
            );

            $response = $this->correctLedgerEntry(
                $payment->getUuid()->toRfc4122(),
                [
                    'amountInCents' => 800,
                    'paymentMethod' => 'CARD',
                    // 'description' => 'Paiement corrigé',
                    'occurredAt' => '2026-07-13T10:00:00+00:00',
                ],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            self::assertSame(
                'PAYMENT',
                $response['type'],
            );

            self::assertSame(
                '8.00',
                $response['amount'],
            );

            self::assertSame(
                'CARD',
                $response['paymentMethod'],
            );

            $entityManager->clear();

            $payment = $this->findLedgerEntry($payment->getUuid()->toRfc4122());

            self::assertTrue(
                $payment->isCancelled(),
            );

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());

            self::assertSame(
                1200,
                $this->customerBalanceService->getBalanceInCents($customer),
            );
            self::assertCount(
                4,
                $customer->getLedgerEntries()
            );
        });
    }

    public function testCannotCorrectAlreadyReversedEntry(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt(
                $customer,
                1000,
                true
            );

            $this->reverseLedgerEntry($entry->getUuid()->toRfc4122());
            $this->assertOk();

            $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                [
                    'amountInCents' => 1500,
                    'description' => 'Impossible',
                    'occurredAt' => '2026-07-13T10:00:00+00:00',
                ],
            );
            $this->assertConflict();
        });
    }

    /**
     * Une écriture plus ancienne que la dernière peut être corrigée ou annulée (ADR 0005).
     *
     * @throws \Throwable
     */
    public function testAnyActiveEntryCanBeReversedOrCorrected(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $older = $this->createDebt($customer, 1000, true);
            $older->setOccurredAt(new \DateTimeImmutable('2026-01-10 09:00:00'));
            $this->getEntityManager()->flush();
            $this->createDebt($customer, 2000, true);

            // Modification de la seule description d'une écriture ancienne : acceptée, sur place.
            $this->correctLedgerEntry($older->getUuid()->toRfc4122(), [
                'amountInCents' => 1000,
                'description' => 'Nouvelle description',
            ]);
            $this->assertOk();

            // Correction du montant d'une écriture ancienne : acceptée, la date d'origine est conservée.
            $correction = $this->correctLedgerEntry(
                $older->getUuid()->toRfc4122(),
                ['amountInCents' => 1500, 'description' => 'Nouvelle description'],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );
            self::assertSame('2026-01-10T09:00:00+00:00', $correction['occurredAt']);

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());
            self::assertSame(3500, $this->customerBalanceService->getBalanceInCents($customer));

            // Annulation d'une écriture qui n'est pas la dernière : acceptée.
            $third = $this->createDebt($customer, 700, true);
            $this->reverseLedgerEntry($correction['uuid']);
            $this->assertOk();

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());
            // La correction annulée rétablit la dette d'origine (1000) : 1000 + 2000 + 700.
            self::assertSame(3700, $this->customerBalanceService->getBalanceInCents($customer));
            self::assertFalse($this->findLedgerEntry($third->getUuid()->toRfc4122())->isCancelled());
        });
    }

    /**
     * Une écriture technique d'annulation ne s'annule pas et ne se corrige pas.
     *
     * @throws \Throwable
     */
    public function testReversalEntryCannotBeReversedOrCorrected(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();
            $entry = $this->createDebt($customer, 1000, true);
            $this->createDebt($customer, 2000);

            $reversal = $this->reverseLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            $this->reverseLedgerEntry($reversal['uuid'], function (): void {
                $this->assertConflict();
            });

            $this->correctLedgerEntry($reversal['uuid'], ['amountInCents' => 500]);
            $this->assertConflict();

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());
            self::assertSame(2000, $this->customerBalanceService->getBalanceInCents($customer));
        });
    }

    /**
     * Une correction suivie d'une autre opération peut encore être annulée.
     *
     * @throws \Throwable
     */
    public function testCanUndoACorrectionThatIsNotTheLatestEntry(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt($customer, 1000, true);

            $correction = $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                ['amountInCents' => 1500],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            $this->createDebt($customer, 500);

            // Le reverse d'une correction passe par UndoCorrectionService.
            $this->reverseLedgerEntry($correction['uuid'], function (): void {
                $this->assertOk();
            });

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());
            // Dette d'origine rétablie (1000) + dette suivante (500).
            self::assertSame(1500, $this->customerBalanceService->getBalanceInCents($customer));
        });
    }

    /**
     * Annuler une seconde fois une correction déjà annulée renvoie 409 (et non 500).
     *
     * @throws \Throwable
     */
    public function testCannotUndoACorrectionTwice(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt($customer, 1000, true);

            $correction = $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                ['amountInCents' => 1500],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            $this->reverseLedgerEntry($correction['uuid'], function (): void {
                $this->assertOk();
            });

            $this->reverseLedgerEntry($correction['uuid'], function (ApiResponse $response): void {
                $this->assertConflict();
                self::assertSame('Cette correction est déjà annulée.', $response->apiErrorResponse->message);
            });

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());
            self::assertSame(1000, $this->customerBalanceService->getBalanceInCents($customer));
        });
    }

    /**
     * Le service refuse d'annuler comme une correction une écriture qui n'en est pas une (409).
     * Le contrôleur n'y aiguille que les corrections : ce cas n'est atteignable qu'en appel direct.
     *
     * @throws \Throwable
     */
    public function testUndoCorrectionServiceRejectsAnEntryThatIsNotACorrection(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();
            $entry = $this->createDebt($customer, 1000, true);

            /** @var UndoCorrectionServiceInterface $undoCorrectionService */
            $undoCorrectionService = $this->getService(UndoCorrectionServiceInterface::class);

            try {
                $undoCorrectionService->undo($this->shop, $entry->getUuid()->toRfc4122());
                self::fail('Une exception était attendue.');
            } catch (LedgerEntryIsNotACorrectionException $exception) {
                self::assertSame(409, $exception->getHttpStatus());
            }
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCannotCorrectACorrection(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt(
                $customer,
                1000,
                true
            );

            $correction = $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                [
                    'amountInCents' => 1500,
                ],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            $this->correctLedgerEntry(
                $correction['uuid'],
                [
                    'amountInCents' => 2000,
                ],
            );
            $this->assertConflict();

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());

            // Le solde reste celui de la première correction.
            self::assertSame(
                1500,
                $this->customerBalanceService->getBalanceInCents($customer),
            );
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCanUpdateDescriptionAndDateOfACorrection(): void
    {
        $this->wrapInRollback(function (EntityManagerInterface $entityManager): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt(
                $customer,
                1000,
                true
            );

            $correction = $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                [
                    'amountInCents' => 1500,
                ],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            // Même montant : seules la description et la date changent.
            $response = $this->correctLedgerEntry(
                $correction['uuid'],
                [
                    'amountInCents' => 1500,
                    'description' => 'Nouvelle description',
                    'occurredAt' => '2026-07-13T10:00:00+00:00',
                ],
                function (ApiResponse $response): array {
                    $this->assertOk();

                    return $response->apiSuccessResponse->data;
                }
            );

            // La correction est modifiée sur place.
            self::assertSame($correction['uuid'], $response['uuid']);

            $entityManager->clear();

            $updated = $this->findLedgerEntry($correction['uuid']);
            self::assertSame('Nouvelle description', $updated->getDescription());
            self::assertSame(
                (new \DateTimeImmutable('2026-07-13T10:00:00+00:00'))->getTimestamp(),
                $updated->getOccurredAt()?->getTimestamp(),
            );
            self::assertTrue($updated->isCorrection());

            /** @var Customer $customer */
            $customer = $this->customerRepository->find($customer->getId());

            self::assertSame(
                1500,
                $this->customerBalanceService->getBalanceInCents($customer),
            );

            // Aucune écriture supplémentaire : original, annulation, correction.
            self::assertCount(
                3,
                $customer->getLedgerEntries()
            );
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCannotCorrectAnotherShopEntry(): void
    {
        $this->wrapInRollback(function (): void {
            $otherShop = ShopFactory::new()
                ->create();

            $customer = CustomerFactory::new()
                ->with([
                    'shop' => $otherShop,
                ])
                ->create();

            /** @var LedgerEntry $entry */
            $entry = LedgerEntryFactory::new()
                ->debt()
                ->with([
                    'shop' => $otherShop,
                    'customer' => $customer,
                    'amountInCents' => 1000,
                ])
                ->create();

            $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                [
                    'amountInCents' => 1500,
                    'description' => 'Hack',
                    'occurredAt' => '2026-07-13T10:00:00+00:00',
                ],
            );

            $this->assertNotFound();
        });
    }

    /**
     * @throws \Throwable
     */
    public function testValidationCorrectEntry(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $entry = $this->createDebt(
                $customer,
                1000,
                true
            );

            $this->correctLedgerEntry(
                $entry->getUuid()->toRfc4122(),
                [
                    'amountInCents' => -500,
                ],
            );

            $this->assertValidationError();
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCreateDebtValidationAmountIsRequired(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $this->authenticatedPost(
                sprintf(
                    '/api/ledgers/customers/%s/debts',
                    $customer->getUuid()->toRfc4122(),
                ),
                [
                    'description' => 'Courses alimentaires',
                ],
            );

            $this->assertValidationError();
        });
    }

    /**
     * @throws \Throwable
     */
    public function testCreateDebtValidationAmountMustBePositive(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer();

            $this->authenticatedPost(
                sprintf(
                    '/api/ledgers/customers/%s/debts',
                    $customer->getUuid(),
                ),
                [
                    'amountInCents' => -100,
                    'description' => 'Courses',
                ],
            );

            $this->assertValidationError();
        });
    }

    public function testCreatePaymentValidationPaymentMethod(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer($this->shop);

            $this->createDebt(
                $customer,
                1000,
                true
            );

            $this->authenticatedPost(
                sprintf(
                    '/api/ledgers/customers/%s/payments',
                    $customer->getUuid(),
                ),
                [
                    'amountInCents' => 500,
                    'paymentMethod' => 'BITCOIN',
                ],
            );

            $this->assertValidationError();
        });
    }

    public function testCreatePaymentValidationAmount(): void
    {
        $this->wrapInRollback(function (): void {
            $customer = $this->createCustomer($this->shop);

            $this->createDebt(
                $customer,
                1000,
                true
            );

            $this->authenticatedPost(
                sprintf(
                    '/api/ledgers/customers/%s/payments',
                    $customer->getUuid(),
                ),
                [
                    'amountInCents' => 0,
                    'paymentMethod' => 'CASH',
                ],
            );

            $this->assertValidationError();
        });
    }
}
