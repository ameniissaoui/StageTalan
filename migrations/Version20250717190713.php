<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250717190713 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE employee ADD seniority VARCHAR(10) NOT NULL, DROP seniority_level, DROP salary, DROP exchange_rate, DROP working_days_per_month, DROP daily_rate');
        $this->addSql('ALTER TABLE monthly_activity ADD tj_selling_rate NUMERIC(10, 2) NOT NULL, ADD worked_days INT NOT NULL, ADD inactivity_days INT NOT NULL, DROP working_days_worked, DROP chiffre_affaires, DROP cost, DROP gain_loss, DROP bonus');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE employee ADD seniority_level VARCHAR(20) DEFAULT NULL, ADD salary NUMERIC(10, 2) DEFAULT NULL, ADD exchange_rate NUMERIC(10, 2) DEFAULT NULL, ADD working_days_per_month INT DEFAULT NULL, ADD daily_rate NUMERIC(10, 2) DEFAULT NULL, DROP seniority');
        $this->addSql('ALTER TABLE monthly_activity ADD working_days_worked INT DEFAULT NULL, ADD chiffre_affaires NUMERIC(10, 2) DEFAULT NULL, ADD cost NUMERIC(10, 2) DEFAULT NULL, ADD gain_loss NUMERIC(10, 2) DEFAULT NULL, ADD bonus NUMERIC(10, 2) DEFAULT NULL, DROP tj_selling_rate, DROP worked_days, DROP inactivity_days');
    }
}
