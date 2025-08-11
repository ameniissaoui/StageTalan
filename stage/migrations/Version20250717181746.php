<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250717181746 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE employee ADD salary NUMERIC(10, 2) DEFAULT NULL, ADD exchange_rate NUMERIC(10, 2) DEFAULT NULL, ADD working_days_per_month INT DEFAULT NULL, ADD daily_rate NUMERIC(10, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE monthly_activity ADD working_days_worked INT DEFAULT NULL, ADD chiffre_affaires NUMERIC(10, 2) DEFAULT NULL, ADD cost NUMERIC(10, 2) DEFAULT NULL, ADD gain_loss NUMERIC(10, 2) DEFAULT NULL, ADD bonus NUMERIC(10, 2) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE employee DROP salary, DROP exchange_rate, DROP working_days_per_month, DROP daily_rate');
        $this->addSql('ALTER TABLE monthly_activity DROP working_days_worked, DROP chiffre_affaires, DROP cost, DROP gain_loss, DROP bonus');
    }
}
