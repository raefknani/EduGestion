<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261207165817 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Absence : lien vers Etudiant et Seance (remplace nom_etudiant), unicité étudiant/séance/date.';
    }

    public function preUp(Schema $schema): void
    {
        // nom_etudiant (texte libre) ne peut pas être converti automatiquement
        // en étudiant + séance : on refuse plutôt que de perdre des données.
        $existantes = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM absence');

        $this->abortIf(
            $existantes > 0,
            sprintf('%d absence(s) existante(s) sans étudiant ni séance : à reprendre manuellement avant cette migration.', $existantes)
        );
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE absence ADD etudiant_id INT NOT NULL, ADD seance_id INT NOT NULL, DROP nom_etudiant');
        $this->addSql('ALTER TABLE absence ADD CONSTRAINT FK_765AE0C9DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES etudiant (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE absence ADD CONSTRAINT FK_765AE0C9E3797A94 FOREIGN KEY (seance_id) REFERENCES seance (id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_absence_etudiant_occurrence ON absence (etudiant_id, seance_id, date_absence)');
        $this->addSql('CREATE INDEX IDX_765AE0C9DDEAB1A3 ON absence (etudiant_id)');
        $this->addSql('CREATE INDEX IDX_765AE0C9E3797A94 ON absence (seance_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE absence DROP FOREIGN KEY FK_765AE0C9DDEAB1A3');
        $this->addSql('ALTER TABLE absence DROP FOREIGN KEY FK_765AE0C9E3797A94');
        $this->addSql('DROP INDEX uniq_absence_etudiant_occurrence ON absence');
        $this->addSql('DROP INDEX IDX_765AE0C9DDEAB1A3 ON absence');
        $this->addSql('DROP INDEX IDX_765AE0C9E3797A94 ON absence');
        $this->addSql('ALTER TABLE absence ADD nom_etudiant VARCHAR(100) NOT NULL, DROP etudiant_id, DROP seance_id');
    }
}
