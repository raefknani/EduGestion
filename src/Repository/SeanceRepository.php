<?php

namespace App\Repository;

use App\Entity\Groupe;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;
use App\Service\CreneauSeance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Seance>
 */
class SeanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Seance::class);
    }

    /**
     * Séances du même jour dont la période et les horaires recoupent le créneau.
     * Si des ressources sont fournies, ne garde que les séances qui en partagent
     * au moins une. Relations chargées en une seule requête.
     *
     * @return list<Seance>
     */
    public function findChevauchements(
        CreneauSeance $creneau,
        ?Salle $salle = null,
        ?Professeur $professeur = null,
        ?Groupe $groupe = null
    ): array {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('m', 'sa', 'p', 'g')
            ->join('s.matiere', 'm')
            ->join('s.salle', 'sa')
            ->join('s.professeur', 'p')
            ->join('s.groupe', 'g')
            ->where('s.jourSemaine = :jour')
            ->andWhere('s.dateDebut <= :dateFin')
            ->andWhere('s.dateFin >= :dateDebut')
            ->andWhere('s.heureDebut < :heureFin')
            ->andWhere('s.heureFin > :heureDebut')
            ->setParameter('jour', $creneau->jourSemaine)
            ->setParameter('dateDebut', $creneau->dateDebut, Types::DATE_IMMUTABLE)
            ->setParameter('dateFin', $creneau->dateFin, Types::DATE_IMMUTABLE)
            ->setParameter('heureDebut', $creneau->heureDebut, Types::TIME_IMMUTABLE)
            ->setParameter('heureFin', $creneau->heureFin, Types::TIME_IMMUTABLE)
            ->orderBy('s.heureDebut', 'ASC');

        if ($creneau->seanceId !== null) {
            $qb->andWhere('s.id <> :seanceId')->setParameter('seanceId', $creneau->seanceId);
        }

        $ressources = $qb->expr()->orX();

        foreach (['salle' => $salle, 'professeur' => $professeur, 'groupe' => $groupe] as $champ => $valeur) {
            if ($valeur !== null && $valeur->getId() !== null) {
                $ressources->add("s.$champ = :$champ");
                $qb->setParameter($champ, $valeur);
            }
        }

        if ($ressources->count() > 0) {
            $qb->andWhere($ressources);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Séances dont la période de récurrence recoupe [debut, fin],
     * filtrées éventuellement par groupe, professeur et/ou salle.
     * Relations chargées en une seule requête (emplois du temps).
     *
     * @return list<Seance>
     */
    public function findPourPeriode(
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        ?Groupe $groupe = null,
        ?Professeur $professeur = null,
        ?Salle $salle = null
    ): array {
        $qb = $this->createQueryBuilder('s')
            ->addSelect('m', 'sa', 'p', 'g')
            ->join('s.matiere', 'm')
            ->join('s.salle', 'sa')
            ->join('s.professeur', 'p')
            ->join('s.groupe', 'g')
            ->where('s.dateDebut <= :fin')
            ->andWhere('s.dateFin >= :debut')
            ->setParameter('debut', $debut, Types::DATE_IMMUTABLE)
            ->setParameter('fin', $fin, Types::DATE_IMMUTABLE)
            ->orderBy('s.heureDebut', 'ASC')
            ->addOrderBy('m.nom', 'ASC');

        foreach (['groupe' => $groupe, 'professeur' => $professeur, 'salle' => $salle] as $champ => $valeur) {
            if ($valeur !== null) {
                $qb->andWhere("s.$champ = :$champ")->setParameter($champ, $valeur);
            }
        }

        return $qb->getQuery()->getResult();
    }

    public function professeurAutorise(
        Professeur $professeur,
        \App\Entity\Matiere $matiere,
        Groupe $groupe
    ): bool {
        return (bool) $this->createQueryBuilder('s')
            ->select('s.id')
            ->andWhere('s.professeur = :professeur')
            ->andWhere('s.matiere = :matiere')
            ->andWhere('s.groupe = :groupe')
            ->setParameter('professeur', $professeur)
            ->setParameter('matiere', $matiere)
            ->setParameter('groupe', $groupe)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return array{groupes: int, matieres: int, seances: int}
     */
    public function statistiquesPourProfesseur(Professeur $professeur): array
    {
        $resultat = $this->createQueryBuilder('s')
            ->select(
                'COUNT(DISTINCT g.id) AS groupes',
                'COUNT(DISTINCT m.id) AS matieres',
                'COUNT(s.id) AS seances'
            )
            ->join('s.groupe', 'g')
            ->join('s.matiere', 'm')
            ->andWhere('s.professeur = :professeur')
            ->setParameter('professeur', $professeur)
            ->getQuery()
            ->getSingleResult();

        return [
            'groupes' => (int) $resultat['groupes'],
            'matieres' => (int) $resultat['matieres'],
            'seances' => (int) $resultat['seances'],
        ];
    }
}
