<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126210904 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE annulation_seance (id INT AUTO_INCREMENT NOT NULL, date_annulation DATE NOT NULL, motif VARCHAR(255) NOT NULL, seance_id INT NOT NULL, INDEX IDX_5CC0E264E3797A94 (seance_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE annulation_seance ADD CONSTRAINT FK_5CC0E264E3797A94 FOREIGN KEY (seance_id) REFERENCES seance (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE annulation_seance DROP FOREIGN KEY FK_5CC0E264E3797A94');
        $this->addSql('DROP TABLE annulation_seance');
    }
}
