<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207180908 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Notes : relations académiques, données d’évaluation et conservation des notes historiques à rattacher.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE note ENGINE = InnoDB');
        $this->addSql(
            'ALTER TABLE note
                MODIFY nom_etudiant VARCHAR(100) DEFAULT NULL,
                MODIFY matiere VARCHAR(100) DEFAULT NULL,
                ADD etudiant_id INT DEFAULT NULL,
                ADD matiere_id INT DEFAULT NULL,
                ADD groupe_id INT DEFAULT NULL,
                ADD professeur_id INT DEFAULT NULL,
                ADD evaluation VARCHAR(120) DEFAULT NULL,
                ADD type_evaluation VARCHAR(20) DEFAULT NULL,
                ADD date_evaluation DATE DEFAULT NULL'
        );
        $this->addSql(
            'UPDATE note n
                JOIN etudiant e ON LOWER(TRIM(n.nom_etudiant)) IN (
                    LOWER(CONCAT(e.prenom, \' \', e.nom)),
                    LOWER(CONCAT(e.nom, \' \', e.prenom))
                )
                JOIN matiere m ON LOWER(TRIM(n.matiere)) IN (LOWER(m.nom), LOWER(m.code))
                SET n.etudiant_id = e.id, n.matiere_id = m.id, n.groupe_id = e.groupe_id
                WHERE e.groupe_id IS NOT NULL
                    AND (SELECT COUNT(*) FROM etudiant e2
                        WHERE LOWER(TRIM(n.nom_etudiant)) IN (
                            LOWER(CONCAT(e2.prenom, \' \', e2.nom)),
                            LOWER(CONCAT(e2.nom, \' \', e2.prenom))
                        )) = 1
                    AND (SELECT COUNT(*) FROM matiere m2
                        WHERE LOWER(TRIM(n.matiere)) IN (LOWER(m2.nom), LOWER(m2.code))) = 1'
        );
        $this->addSql(
            'UPDATE note n
                SET n.professeur_id = (
                    SELECT MIN(s.professeur_id)
                    FROM seance s
                    WHERE s.groupe_id = n.groupe_id AND s.matiere_id = n.matiere_id
                    HAVING COUNT(DISTINCT s.professeur_id) = 1
                )
                WHERE n.groupe_id IS NOT NULL AND n.matiere_id IS NOT NULL'
        );
        $this->addSql(
            "UPDATE note
                SET evaluation = CONCAT('Évaluation historique #', id)
                WHERE evaluation IS NULL"
        );
        $this->addSql('ALTER TABLE note MODIFY evaluation VARCHAR(120) NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_note_evaluation ON note (etudiant_id, matiere_id, evaluation, type_evaluation, date_evaluation)');
        $this->addSql('CREATE INDEX IDX_CFBDFA14DDEAB1A3 ON note (etudiant_id)');
        $this->addSql('CREATE INDEX IDX_CFBDFA14F46CD258 ON note (matiere_id)');
        $this->addSql('CREATE INDEX IDX_CFBDFA147A45358C ON note (groupe_id)');
        $this->addSql('CREATE INDEX IDX_CFBDFA14BAB22EE9 ON note (professeur_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_note_evaluation ON note');
        $this->addSql('DROP INDEX IDX_CFBDFA14DDEAB1A3 ON note');
        $this->addSql('DROP INDEX IDX_CFBDFA14F46CD258 ON note');
        $this->addSql('DROP INDEX IDX_CFBDFA147A45358C ON note');
        $this->addSql('DROP INDEX IDX_CFBDFA14BAB22EE9 ON note');
        $this->addSql('UPDATE note n LEFT JOIN etudiant e ON e.id = n.etudiant_id LEFT JOIN matiere m ON m.id = n.matiere_id
            SET n.nom_etudiant = COALESCE(NULLIF(n.nom_etudiant, \'\'), CONCAT(e.prenom, \' \', e.nom), \'Étudiant\'),
                n.matiere = COALESCE(NULLIF(n.matiere, \'\'), m.nom, \'Matière\')');
        $this->addSql('ALTER TABLE note MODIFY nom_etudiant VARCHAR(100) NOT NULL, MODIFY matiere VARCHAR(100) NOT NULL');
        $this->addSql('ALTER TABLE note DROP etudiant_id, DROP matiere_id, DROP groupe_id, DROP professeur_id, DROP evaluation, DROP type_evaluation, DROP date_evaluation');
    }
}
