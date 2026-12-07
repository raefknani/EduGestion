<?php

namespace App\Repository;

use App\Entity\AnnulationSeance;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AnnulationSeance>
 */
class AnnulationSeanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AnnulationSeance::class);
    }

    /**
     * Dates annulées des séances données, sur une période, en une requête.
     *
     * @param list<int|null> $seanceIds
     *
     * @return array<int, array<string, true>> [seanceId => ['Y-m-d' => true]]
     */
    public function findDatesAnnuleesParSeance(
        array $seanceIds,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin
    ): array {
        $seanceIds = array_values(array_unique(array_filter($seanceIds, static fn ($id) => $id !== null)));

        if ($seanceIds === []) {
            return [];
        }

        $lignes = $this->createQueryBuilder('a')
            ->select('IDENTITY(a.seance) AS seanceId', 'a.dateAnnulation AS dateAnnulation')
            ->where('a.seance IN (:ids)')
            ->andWhere('a.dateAnnulation >= :debut')
            ->andWhere('a.dateAnnulation <= :fin')
            ->setParameter('ids', $seanceIds)
            ->setParameter('debut', $debut, Types::DATE_IMMUTABLE)
            ->setParameter('fin', $fin, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getArrayResult();

        $resultat = [];

        foreach ($lignes as $ligne) {
            $date = $ligne['dateAnnulation'];
            $date = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : substr((string) $date, 0, 10);
            $resultat[(int) $ligne['seanceId']][$date] = true;
        }

        return $resultat;
    }

    /**
     * Annulations (avec motif) des séances données sur une période, en une requête.
     *
     * @param list<int|null> $seanceIds
     *
     * @return list<AnnulationSeance>
     */
    public function findParSeancesEtPeriode(
        array $seanceIds,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin
    ): array {
        $seanceIds = array_values(array_unique(array_filter($seanceIds, static fn ($id) => $id !== null)));

        if ($seanceIds === []) {
            return [];
        }

        return $this->createQueryBuilder('a')
            ->where('a.seance IN (:ids)')
            ->andWhere('a.dateAnnulation >= :debut')
            ->andWhere('a.dateAnnulation <= :fin')
            ->setParameter('ids', $seanceIds)
            ->setParameter('debut', $debut, Types::DATE_IMMUTABLE)
            ->setParameter('fin', $fin, Types::DATE_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }
}
