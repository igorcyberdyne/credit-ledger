<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Customer;
use App\Entity\LedgerEntry;
use App\Entity\Shop;
use App\Entity\User;
use App\Enum\CustomerStatusEnum;
use App\Enum\LedgerTypeEnum;
use App\Enum\PaymentMethodEnum;
use App\Enum\UserRoleEnum;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Grand livre des clients, construit comme le ferait l'API (docs/architecture/ledger.md) :
 *
 * - les opérations sont saisies dans l'ordre chronologique, aux heures d'ouverture ;
 * - un paiement ne dépasse jamais le solde restant ;
 * - une annulation crée une écriture inverse (LedgerEntry::reverse()) ;
 * - une correction de montant annule l'écriture et en crée une nouvelle, à la date d'origine ;
 * - annuler une correction rétablit l'opération d'origine, à sa date d'origine.
 *
 * La saisie courante est faite par un employé de la boutique ; les annulations, corrections et
 * rétablissements par le gérant.
 *
 * Chaque client suit un profil métier (voir PROFILE_*), pour que les soldes, les dates de
 * relance (plus ancienne dette impayée, FIFO) et la timeline soient variés.
 */
final class LedgerEntryFixtures extends BaseFixtures implements DependentFixtureInterface
{
    /** Client créé récemment, sans aucune opération. */
    private const string PROFILE_NEW = 'new';
    /** Client à jour : ses dettes sont entièrement payées. */
    private const string PROFILE_SETTLED = 'settled';
    /** Client régulier : achats fréquents et paiements partiels, solde modéré. */
    private const string PROFILE_REGULAR = 'regular';
    /** Client en retard : plus aucun paiement depuis plusieurs semaines. */
    private const string PROFILE_LATE = 'late';
    /** Nouveau client à crédit : quelques dettes ces derniers jours. */
    private const string PROFILE_RECENT = 'recent';

    /** Produits et fourchettes de prix (en centimes), par boutique. */
    private const array CATALOGS = [
        ShopFixtures::SHOP_BALTO_NAME => [
            'Café' => [120, 200],
            'Croissant' => [110, 150],
            'Bière' => [350, 650],
            'Sandwich' => [450, 750],
            'Formule midi' => [1150, 1500],
            'Journal' => [150, 350],
            'Coca-Cola' => [250, 400],
            'Paquet de chips' => [150, 250],
        ],
        ShopFixtures::SHOP_NONO_NAME => [
            'Pain' => [110, 150],
            'Lait' => [110, 190],
            'Huile' => [300, 700],
            'Riz 5 kg' => [800, 1400],
            'Fruits et légumes' => [600, 1800],
            'Produits ménagers' => [500, 1500],
            'Recharge téléphone' => [1000, 2000],
            'Courses de la semaine' => [2500, 6500],
        ],
    ];

    private \DateTimeImmutable $now;
    private ObjectManager $manager;

    /** Solde du client en cours de génération, en centimes. */
    private int $balance = 0;

    /**
     * Opérations prévues plus tard (chèque refusé, correction annulée), exécutées à leur date
     * pour que l'ordre de saisie (celui de la timeline) suive l'ordre chronologique.
     *
     * @var list<array{\DateTimeImmutable, callable(): void}>
     */
    private array $deferred = [];

    /** @var array<string, list<User>> utilisateurs de chaque boutique (hors compte système), par nom */
    private array $usersByShop = [];

    public function load(ObjectManager $manager): void
    {
        $this->manager = $manager;
        $this->now = new \DateTimeImmutable();
        $this->usersByShop = $this->loadShopUsers($manager);

        for ($i = 1; $i <= CustomerFixtures::TOTAL_CUSTOMER_COUNT; ++$i) {
            /** @var Customer $customer */
            $customer = $this->getReference(CustomerFixtures::CUSTOMER_REFERENCE_PREFIX.$i, Customer::class);

            $this->balance = 0;
            $this->deferred = [];
            $this->createHistory($customer, $this->pickProfile($customer));
        }

        $manager->flush();
    }

    private function pickProfile(Customer $customer): string
    {
        // Un client archivé ne doit plus rien et n'achète plus.
        if (CustomerStatusEnum::ARCHIVED === $customer->getStatus()) {
            return self::PROFILE_SETTLED;
        }

        return $this->faker->randomElement([
            ...array_fill(0, 5, self::PROFILE_NEW),
            ...array_fill(0, 20, self::PROFILE_SETTLED),
            ...array_fill(0, 35, self::PROFILE_REGULAR),
            ...array_fill(0, 20, self::PROFILE_LATE),
            ...array_fill(0, 20, self::PROFILE_RECENT),
        ]);
    }

    private function createHistory(Customer $customer, string $profile): void
    {
        if (self::PROFILE_NEW === $profile) {
            return;
        }

        // [premier jour, dernier jour d'activité] en jours avant aujourd'hui, et probabilité
        // qu'une opération soit un paiement.
        [$startDaysAgo, $endDaysAgo, $paymentRate] = match ($profile) {
            self::PROFILE_SETTLED => [$this->faker->numberBetween(90, 150), $this->faker->numberBetween(10, 60), 30],
            self::PROFILE_REGULAR => [$this->faker->numberBetween(60, 120), 0, 25],
            self::PROFILE_LATE => [$this->faker->numberBetween(80, 150), $this->faker->numberBetween(35, 70), 10],
            self::PROFILE_RECENT => [$this->faker->numberBetween(2, 6), 0, 0],
        };

        $day = $startDaysAgo;
        $lastAt = $this->atOpeningHours($startDaysAgo);
        while ($day >= $endDaysAgo) {
            $at = max($this->atOpeningHours($day), $lastAt->modify('+5 minutes'));
            $this->runDeferredUntil($at);
            $lastAt = $at;

            if ($this->balance > 0 && $this->faker->boolean($paymentRate)) {
                $this->createPayment($customer, $at);
            } else {
                $this->createDebtWithPossibleMistake($customer, $at);
            }

            // Prochaine visite dans 1 à 6 jours (1 à 2 jours pour un nouveau client).
            $day -= self::PROFILE_RECENT === $profile
                ? $this->faker->numberBetween(1, 2)
                : $this->faker->numberBetween(1, 6);
        }

        $lastAt = $this->runDeferredUntil($this->now) ?? $lastAt;

        // Le client à jour règle tout ce qu'il doit à sa dernière visite.
        if (self::PROFILE_SETTLED === $profile && $this->balance > 0) {
            $this->payment($customer, min($lastAt->modify('+1 hour'), $this->now), $this->balance, PaymentMethodEnum::CASH, 'Solde du compte');
        }
    }

    private function defer(\DateTimeImmutable $at, callable $action): void
    {
        $this->deferred[] = [$at, $action];
        usort($this->deferred, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
    }

    /**
     * Exécute les opérations prévues jusqu'à $until, et renvoie la date de la dernière.
     */
    private function runDeferredUntil(\DateTimeImmutable $until): ?\DateTimeImmutable
    {
        $last = null;
        while ([] !== $this->deferred && $this->deferred[0][0] <= $until) {
            [$at, $action] = array_shift($this->deferred);
            $action();
            $last = $at;
        }

        return $last;
    }

    /**
     * Une dette, parfois suivie d'une erreur corrigée par le commerçant :
     * annulation (erreur de saisie), correction du montant, ou correction annulée.
     */
    private function createDebtWithPossibleMistake(Customer $customer, \DateTimeImmutable $at): void
    {
        $shop = $customer->getShop();
        [$product, $amount] = $this->pickProduct($shop);
        $debt = $this->debt($customer, $at, $amount, $product);

        $roll = $this->faker->numberBetween(1, 100);

        // Saisie en double ou mauvais client : la dette est annulée quelques minutes après.
        if ($roll <= 5) {
            $this->reverse($debt, $at->modify('+10 minutes'), 'Erreur de saisie');

            return;
        }

        // Mauvais prix : le montant est corrigé, la dette garde sa date d'origine.
        if ($roll <= 10) {
            $this->correct($debt, $at->modify('+30 minutes'), $this->otherPrice($shop, $product, $amount), sprintf('%s (prix corrigé)', $product));

            return;
        }

        // Correction faite par erreur, annulée le lendemain : le montant d'origine est rétabli.
        if ($roll <= 12) {
            $correction = $this->correct($debt, $at->modify('+30 minutes'), $this->otherPrice($shop, $product, $amount), sprintf('%s (prix corrigé)', $product));
            $undoAt = $at->modify('+1 day');
            $this->defer($undoAt, function () use ($correction, $undoAt): void {
                // Le commerçant ne rétablit pas une dette qui rendrait le solde négatif.
                $difference = $correction->getCorrectedEntry()->getAmountInCents() - $correction->getAmountInCents();
                if ($this->balance + $difference >= 0) {
                    $this->undoCorrection($correction, $undoAt);
                }
            });
        }
    }

    /**
     * Un paiement partiel ou total, jamais supérieur au solde.
     * Un chèque sur trois est refusé par la banque quelques jours après : il est annulé.
     */
    private function createPayment(Customer $customer, \DateTimeImmutable $at): void
    {
        $amount = $this->faker->boolean(35)
            ? $this->balance
            : min($this->balance, $this->roundToTenCents($this->faker->numberBetween(100, max(100, (int) ($this->balance * 0.7)))));

        $method = $this->faker->randomElement([
            ...array_fill(0, 70, PaymentMethodEnum::CASH),
            ...array_fill(0, 15, PaymentMethodEnum::CARD),
            ...array_fill(0, 7, PaymentMethodEnum::TRANSFER),
            ...array_fill(0, 6, PaymentMethodEnum::CHECK),
            ...array_fill(0, 2, PaymentMethodEnum::OTHER),
        ]);

        $label = match ($method) {
            PaymentMethodEnum::CASH => 'Paiement espèces',
            PaymentMethodEnum::CARD => 'Paiement CB',
            PaymentMethodEnum::TRANSFER => 'Virement',
            PaymentMethodEnum::CHECK => 'Chèque',
            PaymentMethodEnum::OTHER => 'Paiement mobile',
        };

        $payment = $this->payment($customer, $at, $amount, $method, $label);

        if (PaymentMethodEnum::CHECK === $method && $this->faker->boolean(33)) {
            $refusedAt = $at->modify('+3 days');
            if ($refusedAt < $this->now) {
                $this->defer($refusedAt, fn () => $this->reverse($payment, $refusedAt, 'Chèque refusé par la banque'));
            }
        }
    }

    private function debt(Customer $customer, \DateTimeImmutable $at, int $amount, ?string $description): LedgerEntry
    {
        $entry = $this->newEntry($customer, LedgerTypeEnum::DEBT, $amount, $description, $at, $at);
        $this->balance += $amount;

        return $entry;
    }

    private function payment(Customer $customer, \DateTimeImmutable $at, int $amount, PaymentMethodEnum $method, string $description): LedgerEntry
    {
        $entry = $this->newEntry($customer, LedgerTypeEnum::PAYMENT, $amount, $description, $at, $at)
            ->setPaymentMethod($method);
        $this->balance -= $amount;

        return $entry;
    }

    /**
     * Comme ReverseLedgerEntryService : écriture inverse, avec le motif en description.
     */
    private function reverse(LedgerEntry $entry, \DateTimeImmutable $at, ?string $reason = null): LedgerEntry
    {
        $reversal = $entry->reverse()
            ->setShop($entry->getShop())
            ->setOccurredAt($at);
        $reversal->setCreatedAt($at);
        $this->setAuthor($reversal, $this->getManager($entry->getShop()));

        if (null !== $reason) {
            $reversal->setDescription($reason);
        }

        $this->manager->persist($reversal);
        $this->balance += LedgerTypeEnum::DEBT === $reversal->getType() ? $entry->getAmountInCents() : -$entry->getAmountInCents();

        return $reversal;
    }

    /**
     * Comme CorrectLedgerEntryService : annulation, puis nouvelle écriture à la date d'origine.
     */
    private function correct(LedgerEntry $entry, \DateTimeImmutable $at, int $newAmount, string $description): LedgerEntry
    {
        $this->reverse($entry, $at);

        $correction = $this->newEntry(
            $entry->getCustomer(),
            $entry->getType(),
            $newAmount,
            $description,
            $entry->getOccurredAt(),
            $at,
            $this->getManager($entry->getShop()),
        )->setPaymentMethod($entry->getPaymentMethod());
        $entry->addCorrection($correction);

        $this->balance += LedgerTypeEnum::DEBT === $entry->getType() ? $newAmount : -$newAmount;

        return $correction;
    }

    /**
     * Comme UndoCorrectionService : annulation de la correction, puis rétablissement de
     * l'opération d'origine, avec son montant et sa date.
     */
    private function undoCorrection(LedgerEntry $correction, \DateTimeImmutable $at): LedgerEntry
    {
        $this->reverse($correction, $at);

        $original = $correction->getCorrectedEntry();
        $restored = $this->newEntry(
            $original->getCustomer(),
            $original->getType(),
            $original->getAmountInCents(),
            sprintf('Rétablissement après annulation de correction (%s)', $original->getAmountFormat()),
            $original->getOccurredAt(),
            $at,
            $this->getManager($original->getShop()),
        )->setPaymentMethod($original->getPaymentMethod());

        $this->balance += LedgerTypeEnum::DEBT === $original->getType() ? $original->getAmountInCents() : -$original->getAmountInCents();

        return $restored;
    }

    private function newEntry(
        Customer $customer,
        LedgerTypeEnum $type,
        int $amount,
        ?string $description,
        \DateTimeImmutable $occurredAt,
        \DateTimeImmutable $createdAt,
        ?User $author = null,
    ): LedgerEntry {
        $entry = (new LedgerEntry())
            ->setCustomer($customer)
            ->setShop($customer->getShop())
            ->setType($type)
            ->setAmountInCents($amount)
            ->setDescription($description)
            ->setOccurredAt($occurredAt);
        // Date de saisie : quelques minutes après l'opération.
        $entry->setCreatedAt($createdAt->modify(sprintf('+%d minutes', $this->faker->numberBetween(0, 5))));
        $this->setAuthor($entry, $author ?? $this->faker->randomElement($this->usersByShop[$customer->getShop()->getName()]));

        $this->manager->persist($entry);

        return $entry;
    }

    private function setAuthor(LedgerEntry $entry, User $user): void
    {
        $entry->setCreatedBy($user)->setUpdatedBy($user);
    }

    private function getManager(Shop $shop): User
    {
        foreach ($this->usersByShop[$shop->getName()] as $user) {
            if (in_array(UserRoleEnum::MANAGER->value, $user->getRoles(), true)) {
                return $user;
            }
        }

        throw new \LogicException(sprintf('La boutique %s n\'a pas de gérant.', $shop->getName()));
    }

    /**
     * @return array<string, list<User>>
     */
    private function loadShopUsers(ObjectManager $manager): array
    {
        $usersByShop = [];
        foreach ($manager->getRepository(User::class)->findAll() as $user) {
            if (!in_array(UserRoleEnum::SYSTEM->value, $user->getRoles(), true)) {
                $usersByShop[$user->getShop()->getName()][] = $user;
            }
        }

        return $usersByShop;
    }

    /**
     * @return array{string, int} produit et prix en centimes
     */
    private function pickProduct(Shop $shop): array
    {
        $catalog = self::CATALOGS[$shop->getName()];
        $product = $this->faker->randomKey($catalog);

        return [$product, $this->price($catalog[$product])];
    }

    private function otherPrice(Shop $shop, string $product, int $amount): int
    {
        do {
            $price = $this->price(self::CATALOGS[$shop->getName()][$product]);
        } while ($price === $amount);

        return $price;
    }

    /**
     * @param array{int, int} $range
     */
    private function price(array $range): int
    {
        return $this->roundToTenCents($this->faker->numberBetween($range[0], $range[1]));
    }

    private function roundToTenCents(int $amount): int
    {
        return max(10, (int) (round($amount / 10) * 10));
    }

    /**
     * Une heure d'ouverture (8 h – 19 h), $daysAgo jours avant aujourd'hui, jamais dans le futur.
     */
    private function atOpeningHours(int $daysAgo): \DateTimeImmutable
    {
        $at = $this->now
            ->modify(sprintf('-%d days', $daysAgo))
            ->setTime($this->faker->numberBetween(8, 18), $this->faker->numberBetween(0, 59));

        return min($at, $this->now->modify('-2 hours'));
    }

    public function getDependencies(): array
    {
        return [
            ShopFixtures::class,
            UserFixtures::class,
            CustomerFixtures::class,
        ];
    }
}
