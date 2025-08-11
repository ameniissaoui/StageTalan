<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250731222446 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE project ADD project_date DATE DEFAULT NULL, DROP client, DROP reference, CHANGE name name VARCHAR(500) NOT NULL, CHANGE code code VARCHAR(255) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_2FB3D0EE77153098 ON project (code)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX UNIQ_2FB3D0EE77153098 ON project');
        $this->addSql('ALTER TABLE project ADD client VARCHAR(255) DEFAULT NULL, ADD reference VARCHAR(255) DEFAULT NULL, DROP project_date, CHANGE name name VARCHAR(255) NOT NULL, CHANGE code code VARCHAR(255) DEFAULT NULL');
    }
}
