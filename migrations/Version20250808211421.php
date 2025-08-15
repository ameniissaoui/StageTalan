<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20250808211421 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE project_time_period (id INT AUTO_INCREMENT NOT NULL, project_id INT NOT NULL, time_period DATE NOT NULL, INDEX IDX_5481A6C3166D1F9C (project_id), UNIQUE INDEX unique_project_time_period (project_id, time_period), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('CREATE TABLE project_time_period_employee (project_time_period_id INT NOT NULL, employee_id INT NOT NULL, INDEX IDX_27494AE0974A45A4 (project_time_period_id), INDEX IDX_27494AE08C03F15C (employee_id), PRIMARY KEY(project_time_period_id, employee_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE project_time_period ADD CONSTRAINT FK_5481A6C3166D1F9C FOREIGN KEY (project_id) REFERENCES project (id)');
        $this->addSql('ALTER TABLE project_time_period_employee ADD CONSTRAINT FK_27494AE0974A45A4 FOREIGN KEY (project_time_period_id) REFERENCES project_time_period (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE project_time_period_employee ADD CONSTRAINT FK_27494AE08C03F15C FOREIGN KEY (employee_id) REFERENCES employee (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE project_time_period DROP FOREIGN KEY FK_5481A6C3166D1F9C');
        $this->addSql('ALTER TABLE project_time_period_employee DROP FOREIGN KEY FK_27494AE0974A45A4');
        $this->addSql('ALTER TABLE project_time_period_employee DROP FOREIGN KEY FK_27494AE08C03F15C');
        $this->addSql('DROP TABLE project_time_period');
        $this->addSql('DROP TABLE project_time_period_employee');
    }
}
