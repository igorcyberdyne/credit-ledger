<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Shop;
use App\Entity\SmsReminderRule;
use App\Enum\Reminder\SmsReminderFrequencyEnum;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Règles de relance des boutiques, une par cas de configuration possible.
 *
 * Le délai part de la plus ancienne dette encore impayée (ADR 0002). Une règle ne
 * s'applique que si le solde du client est entre son minimum et son maximum.
 * Variables du message : {firstname}, {balance}, {shopName}.
 */
final class SmsReminderRuleFixtures extends BaseFixtures implements DependentFixtureInterface
{
    public const string RULE_BALTO_FRIENDLY = 'reminder_rule.balto.friendly';
    public const string RULE_BALTO_WEEKLY = 'reminder_rule.balto.weekly';
    public const string RULE_BALTO_FINAL = 'reminder_rule.balto.final';
    public const string RULE_BALTO_DISABLED = 'reminder_rule.balto.disabled';
    public const string RULE_NONO_MONTHLY = 'reminder_rule.nono.monthly';
    public const string RULE_NONO_LARGE_AMOUNT = 'reminder_rule.nono.large_amount';

    public function load(ObjectManager $manager): void
    {
        $rules = [
            // Rappel unique et amical, une semaine après la plus ancienne dette impayée.
            self::RULE_BALTO_FRIENDLY => [
                'shop' => ShopFixtures::SHOP_BALTO,
                'name' => 'Rappel amical',
                'enabled' => true,
                'days' => 7,
                'min' => 500,
                'max' => null,
                'frequency' => SmsReminderFrequencyEnum::ONE_TIME,
                'frequencyDays' => null,
                'maxOccurrences' => null,
                'template' => 'Bonjour {firstname}, petit rappel : il reste {balance} sur votre ardoise chez {shopName}. Merci et à bientôt !',
            ],
            // Relance récurrente : tous les 7 jours à partir de J+14, 4 SMS au plus.
            self::RULE_BALTO_WEEKLY => [
                'shop' => ShopFixtures::SHOP_BALTO,
                'name' => 'Relance hebdomadaire',
                'enabled' => true,
                'days' => 14,
                'min' => 2000,
                'max' => null,
                'frequency' => SmsReminderFrequencyEnum::RECURRING,
                'frequencyDays' => 7,
                'maxOccurrences' => 4,
                'template' => 'Bonjour {firstname}, votre ardoise chez {shopName} s\'élève à {balance}. Merci de passer la régler dès que possible.',
            ],
            // Dernier rappel, ferme, pour les dettes importantes et anciennes.
            self::RULE_BALTO_FINAL => [
                'shop' => ShopFixtures::SHOP_BALTO,
                'name' => 'Dernier rappel',
                'enabled' => true,
                'days' => 45,
                'min' => 5000,
                'max' => null,
                'frequency' => SmsReminderFrequencyEnum::ONE_TIME,
                'frequencyDays' => null,
                'maxOccurrences' => null,
                'template' => '{firstname}, votre dette de {balance} chez {shopName} n\'est toujours pas réglée. Merci de la régler cette semaine.',
            ],
            // Règle désactivée par le commerçant : jamais appliquée.
            self::RULE_BALTO_DISABLED => [
                'shop' => ShopFixtures::SHOP_BALTO,
                'name' => 'Rappel petits montants (désactivé)',
                'enabled' => false,
                'days' => 3,
                'min' => 0,
                'max' => 500,
                'frequency' => SmsReminderFrequencyEnum::ONE_TIME,
                'frequencyDays' => null,
                'maxOccurrences' => null,
                'template' => 'Bonjour {firstname}, vous devez {balance} chez {shopName}.',
            ],
            // Relance mensuelle sans limite d'envois, pour les soldes entre 10 € et 300 €.
            self::RULE_NONO_MONTHLY => [
                'shop' => ShopFixtures::SHOP_NONO,
                'name' => 'Relance mensuelle',
                'enabled' => true,
                'days' => 30,
                'min' => 1000,
                'max' => 30000,
                'frequency' => SmsReminderFrequencyEnum::RECURRING,
                'frequencyDays' => 30,
                'maxOccurrences' => null,
                'template' => 'Bonjour {firstname}, votre compte chez {shopName} présente un solde de {balance}. Bonne journée !',
            ],
            // Rappel rapide pour les gros montants (au-delà de 300 €).
            self::RULE_NONO_LARGE_AMOUNT => [
                'shop' => ShopFixtures::SHOP_NONO,
                'name' => 'Gros montant',
                'enabled' => true,
                'days' => 3,
                'min' => 30001,
                'max' => null,
                'frequency' => SmsReminderFrequencyEnum::ONE_TIME,
                'frequencyDays' => null,
                'maxOccurrences' => null,
                'template' => 'Bonjour {firstname}, votre solde chez {shopName} atteint {balance}. Pouvez-vous passer en régler une partie ?',
            ],
        ];

        foreach ($rules as $reference => $data) {
            $rule = (new SmsReminderRule())
                ->setShop($this->getReference($data['shop'], Shop::class))
                ->setName($data['name'])
                ->setEnabled($data['enabled'])
                ->setDaysAfterReferenceDate($data['days'])
                ->setMinAmountInCents($data['min'])
                ->setMaxAmountInCents($data['max'])
                ->setFrequency($data['frequency'])
                ->setFrequencyDays($data['frequencyDays'])
                ->setMaxOccurrences($data['maxOccurrences'])
                ->setMessageTemplate($data['template']);

            $manager->persist($rule);
            $this->addReference($reference, $rule);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            ShopFixtures::class,
        ];
    }
}
