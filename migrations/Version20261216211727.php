<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261216211727 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE shop_sms_configuration RENAME INDEX uniq_bea559624d16c4dd TO uniq_shop_sms_configuration_shop');
        $this->addSql('ALTER TABLE sms_reminder_rule CHANGE days_after_creation days_after_reference_date INT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE shop_sms_configuration RENAME INDEX uniq_shop_sms_configuration_shop TO UNIQ_BEA559624D16C4DD');
        $this->addSql('ALTER TABLE sms_reminder_rule CHANGE days_after_reference_date days_after_creation INT NOT NULL');
    }
}
