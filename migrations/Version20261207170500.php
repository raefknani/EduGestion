<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * La table absence a été créée en MyISAM (moteur par défaut du serveur) :
 * MyISAM ignore les clés étrangères et les transactions. Passage en InnoDB,
 * comme les autres tables métier, puis création des clés étrangères.
 */
final class Version20261207170500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Absence : moteur InnoDB et clés étrangères vers etudiant/seance.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE absence ENGINE = InnoDB');
        $this->addSql('ALTER TABLE absence ADD CONSTRAINT FK_765AE0C9DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE absence ADD CONSTRAINT FK_765AE0C9E3797A94 FOREIGN KEY (seance_id) REFERENCES seance (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE absence DROP FOREIGN KEY FK_765AE0C9DDEAB1A3');
        $this->addSql('ALTER TABLE absence DROP FOREIGN KEY FK_765AE0C9E3797A94');
    }
}
