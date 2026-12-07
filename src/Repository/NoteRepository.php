<?php

namespace App\Repository;

use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\Matiere;
use App\Entity\Note;
use App\Entity\Professeur;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Note>
 */
class NoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Note::class);
    }

    /**
     * @param array{groupe?: Groupe, matiere?: Matiere, professeur?: Professeur} $filtres
     *
     * @return list<Note>
     */
    public function rechercher(array $filtres = []): array
    {
        $query = $this->createQueryBuilder('n')
            ->addSelect('e', 'm', 'g', 'p')
            ->leftJoin('n.etudiant', 'e')
            ->leftJoin('n.matiere', 'm')
            ->leftJoin('n.groupe', 'g')
            ->leftJoin('n.professeur', 'p')
            ->orderBy('n.dateEvaluation', 'DESC')
            ->addOrderBy('e.nom', 'ASC')
            ->addOrderBy('e.prenom', 'ASC');

        foreach (['groupe', 'matiere', 'professeur'] as $champ) {
            if (isset($filtres[$champ])) {
                $query->andWhere("n.$champ = :$champ")->setParameter($champ, $filtres[$champ]);
            }
        }

        return $query->getQuery()->getResult();
    }

    /**
     * @return list<Note>
     */
    public function findForEtudiant(Etudiant $etudiant): array
    {
        return $this->createQueryBuilder('n')
            ->addSelect('m', 'p')
            ->join('n.matiere', 'm')
            ->leftJoin('n.professeur', 'p')
            ->andWhere('n.etudiant = :etudiant')
            ->setParameter('etudiant', $etudiant)
            ->orderBy('m.nom', 'ASC')
            ->addOrderBy('n.dateEvaluation', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return array{
     *     total: int,
     *     moyenne: float|null,
     *     parMatiere: list<array{matiere: string, total: int, moyenne: float}>
     * }
     */
    public function statistiquesGenerales(): array
    {
        $totaux = $this->createQueryBuilder('n')
            ->select('COUNT(n.id) AS total', 'AVG(n.note) AS moyenne')
            ->getQuery()
            ->getSingleResult();

        $parMatiere = $this->createQueryBuilder('n')
            ->select('m.nom AS matiere', 'COUNT(n.id) AS total', 'AVG(n.note) AS moyenne')
            ->join('n.matiere', 'm')
            ->groupBy('m.id', 'm.nom')
            ->orderBy('m.nom', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return [
            'total' => (int) $totaux['total'],
            'moyenne' => $totaux['moyenne'] !== null ? (float) $totaux['moyenne'] : null,
            'parMatiere' => array_map(static fn (array $stat): array => [
                'matiere' => $stat['matiere'],
                'total' => (int) $stat['total'],
                'moyenne' => round((float) $stat['moyenne'], 2),
            ], $parMatiere),
        ];
    }

    /**
     * @return array{
     *     total: int,
     *     moyenne: float|null,
     *     parMatiere: list<array{matiere: string, total: int, moyenne: float}>
     * }
     */
    public function resumePourEtudiant(Etudiant $etudiant): array
    {
        $lignes = $this->createQueryBuilder('n')
            ->select('m.nom AS matiere', 'COUNT(n.id) AS total', 'AVG(n.note) AS moyenne')
            ->join('n.matiere', 'm')
            ->andWhere('n.etudiant = :etudiant')
            ->setParameter('etudiant', $etudiant)
            ->groupBy('m.id', 'm.nom')
            ->orderBy('m.nom', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $nombreNotes = 0;
        $sommePonderee = 0.0;
        $parMatiere = [];

        foreach ($lignes as $ligne) {
            $total = (int) $ligne['total'];
            $moyenne = (float) $ligne['moyenne'];
            $nombreNotes += $total;
            $sommePonderee += $moyenne * $total;
            $parMatiere[] = [
                'matiere' => $ligne['matiere'],
                'total' => $total,
                'moyenne' => round($moyenne, 2),
            ];
        }

        return [
            'total' => $nombreNotes,
            'moyenne' => $nombreNotes > 0 ? round($sommePonderee / $nombreNotes, 2) : null,
            'parMatiere' => $parMatiere,
        ];
    }

    /**
     * @return list<Note>
     */
    public function findDernieresPourEtudiant(Etudiant $etudiant, int $limite = 5): array
    {
        return $this->createQueryBuilder('n')
            ->addSelect('m', 'p')
            ->join('n.matiere', 'm')
            ->leftJoin('n.professeur', 'p')
            ->andWhere('n.etudiant = :etudiant')
            ->setParameter('etudiant', $etudiant)
            ->orderBy('n.dateEvaluation', 'DESC')
            ->addOrderBy('n.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Note>
     */
    public function findForProfesseur(Professeur $professeur): array
    {
        return $this->createQueryBuilder('n')
            ->addSelect('e', 'm', 'g')
            ->join('n.etudiant', 'e')
            ->join('n.matiere', 'm')
            ->join('n.groupe', 'g')
            ->andWhere('n.professeur = :professeur')
            ->setParameter('professeur', $professeur)
            ->orderBy('n.dateEvaluation', 'DESC')
            ->addOrderBy('e.nom', 'ASC')
            ->addOrderBy('e.prenom', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
