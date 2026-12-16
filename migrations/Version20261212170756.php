<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261212170756 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE shop_sms_configuration (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, uuid BINARY(16) NOT NULL, enabled TINYINT NOT NULL, sender_name VARCHAR(11) DEFAULT NULL, sending_start_time VARCHAR(5) NOT NULL, sending_end_time VARCHAR(5) NOT NULL, deleted_by_id INT DEFAULT NULL, shop_id INT NOT NULL, created_by_id INT NOT NULL, updated_by_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_BEA55962D17F50A6 (uuid), INDEX IDX_BEA55962C76F1F52 (deleted_by_id), UNIQUE INDEX UNIQ_BEA559624D16C4DD (shop_id), INDEX IDX_BEA55962B03A8386 (created_by_id), INDEX IDX_BEA55962896DBBDE (updated_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb3 COLLATE `utf8mb3_unicode_ci`');
        $this->addSql('CREATE TABLE sms_message (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, uuid BINARY(16) NOT NULL, phone_number VARCHAR(30) NOT NULL, content LONGTEXT NOT NULL, scheduled_at DATETIME NOT NULL, sent_at DATETIME DEFAULT NULL, status VARCHAR(20) NOT NULL, provider_message_id VARCHAR(150) DEFAULT NULL, error_message LONGTEXT DEFAULT NULL, attempt_count INT NOT NULL, idempotency_key VARCHAR(100) NOT NULL, deleted_by_id INT DEFAULT NULL, cycle_id INT NOT NULL, UNIQUE INDEX UNIQ_46A7FBA5D17F50A6 (uuid), INDEX IDX_46A7FBA5C76F1F52 (deleted_by_id), INDEX idx_sms_message_status_scheduled (status, scheduled_at), INDEX idx_sms_message_cycle (cycle_id), UNIQUE INDEX uniq_sms_message_idempotency (idempotency_key), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb3 COLLATE `utf8mb3_unicode_ci`');
        $this->addSql('CREATE TABLE sms_reminder_cycle (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, uuid BINARY(16) NOT NULL, reference_date DATETIME NOT NULL, started_at DATETIME NOT NULL, status VARCHAR(20) NOT NULL, sent_count INT NOT NULL, last_sent_at DATETIME DEFAULT NULL, next_send_at DATETIME DEFAULT NULL, completed_at DATETIME DEFAULT NULL, deleted_by_id INT DEFAULT NULL, customer_id INT NOT NULL, rule_id INT NOT NULL, UNIQUE INDEX UNIQ_2A899EDBD17F50A6 (uuid), INDEX IDX_2A899EDBC76F1F52 (deleted_by_id), INDEX IDX_2A899EDB9395C3F3 (customer_id), INDEX IDX_2A899EDB744E0351 (rule_id), INDEX idx_sms_cycle_customer_status (customer_id, status), INDEX idx_sms_cycle_next_send (status, next_send_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb3 COLLATE `utf8mb3_unicode_ci`');
        $this->addSql('CREATE TABLE sms_reminder_rule (id INT AUTO_INCREMENT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, deleted_at DATETIME DEFAULT NULL, uuid BINARY(16) NOT NULL, name VARCHAR(120) NOT NULL, enabled TINYINT NOT NULL, days_after_creation INT NOT NULL, min_amount_in_cents INT NOT NULL, max_amount_in_cents INT DEFAULT NULL, frequency VARCHAR(20) NOT NULL, frequency_days INT DEFAULT NULL, max_occurrences INT DEFAULT NULL, message_template LONGTEXT NOT NULL, deleted_by_id INT DEFAULT NULL, shop_id INT NOT NULL, UNIQUE INDEX UNIQ_F624524DD17F50A6 (uuid), INDEX IDX_F624524DC76F1F52 (deleted_by_id), INDEX IDX_F624524D4D16C4DD (shop_id), INDEX idx_sms_rule_shop_enabled (shop_id, enabled), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb3 COLLATE `utf8mb3_unicode_ci`');
        $this->addSql('ALTER TABLE shop_sms_configuration ADD CONSTRAINT FK_BEA55962C76F1F52 FOREIGN KEY (deleted_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE shop_sms_configuration ADD CONSTRAINT FK_BEA559624D16C4DD FOREIGN KEY (shop_id) REFERENCES shop (id)');
        $this->addSql('ALTER TABLE shop_sms_configuration ADD CONSTRAINT FK_BEA55962B03A8386 FOREIGN KEY (created_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE shop_sms_configuration ADD CONSTRAINT FK_BEA55962896DBBDE FOREIGN KEY (updated_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE sms_message ADD CONSTRAINT FK_46A7FBA5C76F1F52 FOREIGN KEY (deleted_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE sms_message ADD CONSTRAINT FK_46A7FBA55EC1162 FOREIGN KEY (cycle_id) REFERENCES sms_reminder_cycle (id)');
        $this->addSql('ALTER TABLE sms_reminder_cycle ADD CONSTRAINT FK_2A899EDBC76F1F52 FOREIGN KEY (deleted_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE sms_reminder_cycle ADD CONSTRAINT FK_2A899EDB9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id)');
        $this->addSql('ALTER TABLE sms_reminder_cycle ADD CONSTRAINT FK_2A899EDB744E0351 FOREIGN KEY (rule_id) REFERENCES sms_reminder_rule (id)');
        $this->addSql('ALTER TABLE sms_reminder_rule ADD CONSTRAINT FK_F624524DC76F1F52 FOREIGN KEY (deleted_by_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE sms_reminder_rule ADD CONSTRAINT FK_F624524D4D16C4DD FOREIGN KEY (shop_id) REFERENCES shop (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE shop_sms_configuration DROP FOREIGN KEY FK_BEA55962C76F1F52');
        $this->addSql('ALTER TABLE shop_sms_configuration DROP FOREIGN KEY FK_BEA559624D16C4DD');
        $this->addSql('ALTER TABLE shop_sms_configuration DROP FOREIGN KEY FK_BEA55962B03A8386');
        $this->addSql('ALTER TABLE shop_sms_configuration DROP FOREIGN KEY FK_BEA55962896DBBDE');
        $this->addSql('ALTER TABLE sms_message DROP FOREIGN KEY FK_46A7FBA5C76F1F52');
        $this->addSql('ALTER TABLE sms_message DROP FOREIGN KEY FK_46A7FBA55EC1162');
        $this->addSql('ALTER TABLE sms_reminder_cycle DROP FOREIGN KEY FK_2A899EDBC76F1F52');
        $this->addSql('ALTER TABLE sms_reminder_cycle DROP FOREIGN KEY FK_2A899EDB9395C3F3');
        $this->addSql('ALTER TABLE sms_reminder_cycle DROP FOREIGN KEY FK_2A899EDB744E0351');
        $this->addSql('ALTER TABLE sms_reminder_rule DROP FOREIGN KEY FK_F624524DC76F1F52');
        $this->addSql('ALTER TABLE sms_reminder_rule DROP FOREIGN KEY FK_F624524D4D16C4DD');
        $this->addSql('DROP TABLE shop_sms_configuration');
        $this->addSql('DROP TABLE sms_message');
        $this->addSql('DROP TABLE sms_reminder_cycle');
        $this->addSql('DROP TABLE sms_reminder_rule');
    }
}
