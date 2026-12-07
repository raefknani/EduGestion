<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Groupe;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Etudiant>
 */
class EtudiantRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Etudiant::class);
    }

    /**
     * @param list<Groupe> $groupes
     *
     * @return array<int, int> effectif par identifiant de groupe
     */
    public function compterParGroupes(array $groupes): array
    {
        if ($groupes === []) {
            return [];
        }

        $lignes = $this->createQueryBuilder('e')
            ->select('IDENTITY(e.groupe) AS groupeId', 'COUNT(e.id) AS total')
            ->where('e.groupe IN (:groupes)')
            ->setParameter('groupes', $groupes)
            ->groupBy('e.groupe')
            ->getQuery()
            ->getArrayResult();

        $effectifs = [];
        foreach ($lignes as $ligne) {
            $effectifs[(int) $ligne['groupeId']] = (int) $ligne['total'];
        }

        return $effectifs;
    }

//    /**
//     * @return Etudiant[] Returns an array of Etudiant objects
//     */
//    public function findByExampleField($value): array
//    {
//        return $this->createQueryBuilder('e')
//            ->andWhere('e.exampleField = :val')
//            ->setParameter('val', $value)
//            ->orderBy('e.id', 'ASC')
//            ->setMaxResults(10)
//            ->getQuery()
//            ->getResult()
//        ;
//    }

//    public function findOneBySomeField($value): ?Etudiant
//    {
//        return $this->createQueryBuilder('e')
//            ->andWhere('e.exampleField = :val')
//            ->setParameter('val', $value)
//            ->getQuery()
//            ->getOneOrNullResult()
//        ;
//    }
}
