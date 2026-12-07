<?php

namespace App\Repository;

use App\Entity\Absence;
use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Professeur;
use App\Entity\Seance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Absence>
 *
 * Filtres acceptés (tous optionnels) :
 *   etudiant: Etudiant, groupe: Groupe, matiere: Matiere, professeur: Professeur,
 *   du: \DateTimeImmutable, au: \DateTimeImmutable, justifiee: bool
 */
class AbsenceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Absence::class);
    }

    /**
     * Absences filtrées, relations chargées en une requête, plus récentes d'abord.
     *
     * @return list<Absence>
     */
    public function rechercher(array $filtres = []): array
    {
        return $this->filtrer($this->requeteDeBase(), $filtres)
            ->orderBy('a.dateAbsence', 'DESC')
            ->addOrderBy('s.heureDebut', 'DESC')
            ->addOrderBy('e.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Totaux et répartitions pour les mêmes filtres que rechercher().
     *
     * @return array{
     *     total: int, justifiees: int, nonJustifiees: int,
     *     parMatiere: list<array{libelle: string, total: int, justifiees: int}>,
     *     parGroupe: list<array{libelle: string, total: int, justifiees: int}>,
     *     parEtudiant: list<array{libelle: string, groupe: string, total: int, justifiees: int}>
     * }
     */
    public function statistiques(array $filtres = [], int $limiteEtudiants = 10): array
    {
        $totaux = $this->filtrer($this->createQueryBuilder('a')
            ->join('a.etudiant', 'e')
            ->join('a.seance', 's'), $filtres)
            ->select('COUNT(a.id) AS total', 'COALESCE(SUM(CASE WHEN a.justifiee = true THEN 1 ELSE 0 END), 0) AS justifiees')
            ->getQuery()
            ->getSingleResult();

        // Une requête GROUP BY par répartition (matière, groupe, étudiant).
        $repartition = function (string $cle, string $libelles, ?int $limite = null) use ($filtres): array {
            $qb = $this->filtrer($this->createQueryBuilder('a')
                ->join('a.etudiant', 'e')
                ->leftJoin('e.groupe', 'eg')
                ->join('a.seance', 's')
                ->join('s.matiere', 'm')
                ->join('s.groupe', 'g'), $filtres)
                ->select('COUNT(a.id) AS total', 'SUM(CASE WHEN a.justifiee = true THEN 1 ELSE 0 END) AS justifiees')
                ->addSelect($libelles)
                ->groupBy($cle)
                ->orderBy('total', 'DESC');

            if ($limite !== null) {
                $qb->setMaxResults($limite);
            }

            return $qb->getQuery()->getArrayResult();
        };

        $normaliser = static fn (array $lignes, callable $libelle): array => array_map(
            static fn (array $l): array => [
                'libelle' => $libelle($l),
                'total' => (int) $l['total'],
                'justifiees' => (int) $l['justifiees'],
            ] + (isset($l['groupe']) ? ['groupe' => $l['groupe']] : []),
            $lignes
        );

        $total = (int) $totaux['total'];
        $justifiees = (int) $totaux['justifiees'];

        return [
            'total' => $total,
            'justifiees' => $justifiees,
            'nonJustifiees' => $total - $justifiees,
            'parMatiere' => $normaliser(
                $repartition('m.id, m.nom', 'm.nom AS nom'),
                static fn (array $l) => $l['nom']
            ),
            'parGroupe' => $normaliser(
                $repartition('g.id, g.nom', 'g.nom AS nom'),
                static fn (array $l) => $l['nom']
            ),
            'parEtudiant' => $normaliser(
                $repartition('e.id, e.prenom, e.nom, eg.nom', "CONCAT(e.prenom, ' ', e.nom) AS nom, eg.nom AS groupe", $limiteEtudiants),
                static fn (array $l) => $l['nom']
            ),
        ];
    }

    /**
     * Absences d'une occurrence, indexées par identifiant d'étudiant (appel).
     *
     * @return array<int, Absence>
     */
    public function findPourOccurrence(Seance $seance, \DateTimeImmutable $date): array
    {
        $absences = $this->createQueryBuilder('a')
            ->addSelect('e')
            ->join('a.etudiant', 'e')
            ->where('a.seance = :seance')
            ->andWhere('a.dateAbsence = :date')
            ->setParameter('seance', $seance)
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();

        $parEtudiant = [];
        foreach ($absences as $absence) {
            $parEtudiant[$absence->getEtudiant()->getId()] = $absence;
        }

        return $parEtudiant;
    }

    /**
     * Nombre d'absents par occurrence pour un ensemble de séances et une période.
     *
     * @param list<int> $seanceIds
     *
     * @return array<string, int> clé « seanceId_Y-m-d »
     */
    public function compterParOccurrence(array $seanceIds, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        if ($seanceIds === []) {
            return [];
        }

        $lignes = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.seance) AS seanceId', 'a.dateAbsence AS date', 'COUNT(a.id) AS total')
            ->where('a.seance IN (:ids)')
            ->andWhere('a.dateAbsence BETWEEN :du AND :au')
            ->groupBy('a.seance', 'a.dateAbsence')
            ->setParameter('ids', $seanceIds)
            ->setParameter('du', $du, Types::DATE_IMMUTABLE)
            ->setParameter('au', $au, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        $resultat = [];
        foreach ($lignes as $l) {
            $date = $l['date'] instanceof \DateTimeInterface ? $l['date']->format('Y-m-d') : substr((string) $l['date'], 0, 10);
            $resultat[$l['seanceId'] . '_' . $date] = (int) $l['total'];
        }

        return $resultat;
    }

    private function requeteDeBase(): QueryBuilder
    {
        return $this->createQueryBuilder('a')
            ->addSelect('e', 's', 'm', 'p', 'g', 'sa')
            ->join('a.etudiant', 'e')
            ->join('a.seance', 's')
            ->join('s.matiere', 'm')
            ->join('s.professeur', 'p')
            ->join('s.groupe', 'g')
            ->join('s.salle', 'sa');
    }

    private function filtrer(QueryBuilder $qb, array $filtres): QueryBuilder
    {
        if (($filtres['etudiant'] ?? null) instanceof Etudiant) {
            $qb->andWhere('a.etudiant = :etudiant')->setParameter('etudiant', $filtres['etudiant']);
        }
        if (($filtres['groupe'] ?? null) instanceof Groupe) {
            $qb->andWhere('s.groupe = :groupe')->setParameter('groupe', $filtres['groupe']);
        }
        if (($filtres['matiere'] ?? null) instanceof Matiere) {
            $qb->andWhere('s.matiere = :matiere')->setParameter('matiere', $filtres['matiere']);
        }
        if (($filtres['professeur'] ?? null) instanceof Professeur) {
            $qb->andWhere('s.professeur = :professeur')->setParameter('professeur', $filtres['professeur']);
        }
        if (($filtres['du'] ?? null) instanceof \DateTimeImmutable) {
            $qb->andWhere('a.dateAbsence >= :du')->setParameter('du', $filtres['du'], Types::DATE_IMMUTABLE);
        }
        if (($filtres['au'] ?? null) instanceof \DateTimeImmutable) {
            $qb->andWhere('a.dateAbsence <= :au')->setParameter('au', $filtres['au'], Types::DATE_IMMUTABLE);
        }
        if (\is_bool($filtres['justifiee'] ?? null)) {
            $qb->andWhere('a.justifiee = :justifiee')->setParameter('justifiee', $filtres['justifiee']);
        }

        return $qb;
    }
}
