<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261213183139 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE sms_message DROP FOREIGN KEY `FK_46A7FBA55EC1162`');
        $this->addSql('ALTER TABLE sms_message CHANGE cycle_id cycle_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE sms_message ADD CONSTRAINT FK_46A7FBA55EC1162 FOREIGN KEY (cycle_id) REFERENCES sms_reminder_cycle (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE sms_message DROP FOREIGN KEY FK_46A7FBA55EC1162');
        $this->addSql('ALTER TABLE sms_message CHANGE cycle_id cycle_id INT NOT NULL');
        $this->addSql('ALTER TABLE sms_message ADD CONSTRAINT `FK_46A7FBA55EC1162` FOREIGN KEY (cycle_id) REFERENCES sms_reminder_cycle (id)');
    }
}
