<?php

namespace App\Service;

use App\Entity\Absence;
use App\Entity\Etudiant;
use App\Entity\Seance;
use App\Repository\AbsenceRepository;
use App\Repository\EtudiantRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Appel d'une occurrence de séance par le professeur.
 *
 * - Les étudiants proposés sont ceux du groupe de la séance.
 * - Cocher crée l'absence (jamais de doublon : on part des absences existantes).
 * - Décocher supprime l'absence, SAUF si l'administration l'a justifiée :
 *   une absence justifiée est conservée telle quelle.
 */
class AppelService
{
    public function __construct(
        private EntityManagerInterface $em,
        private AbsenceRepository $absenceRepository,
        private EtudiantRepository $etudiantRepository,
        private OccurrenceVerifier $occurrenceVerifier,
    ) {
    }

    /** @return list<Etudiant> */
    public function etudiants(Seance $seance): array
    {
        return $this->etudiantRepository->findBy(
            ['groupe' => $seance->getGroupe()],
            ['nom' => 'ASC', 'prenom' => 'ASC']
        );
    }

    /**
     * @param list<int|string> $absentsIds identifiants des étudiants cochés absents
     *
     * @return array{ajoutees: int, supprimees: int, justifieesConservees: int}
     *
     * @throws \DomainException si l'occurrence n'est pas valide (mauvais jour, future, annulée…)
     */
    public function enregistrer(Seance $seance, \DateTimeImmutable $date, array $absentsIds): array
    {
        $erreur = $this->occurrenceVerifier->erreur($seance, $date);
        if ($erreur !== null) {
            throw new \DomainException($erreur);
        }

        $absentsIds = array_map('intval', $absentsIds);
        $existantes = $this->absenceRepository->findPourOccurrence($seance, $date);
        $bilan = ['ajoutees' => 0, 'supprimees' => 0, 'justifieesConservees' => 0];

        foreach ($this->etudiants($seance) as $etudiant) {
            $id = $etudiant->getId();
            $absent = \in_array($id, $absentsIds, true);
            $absence = $existantes[$id] ?? null;

            if ($absent && $absence === null) {
                $this->em->persist(
                    (new Absence())->setEtudiant($etudiant)->setSeance($seance)->setDateAbsence($date)
                );
                ++$bilan['ajoutees'];
            } elseif (!$absent && $absence !== null) {
                if ($absence->isJustifiee()) {
                    ++$bilan['justifieesConservees'];
                } else {
                    $this->em->remove($absence);
                    ++$bilan['supprimees'];
                }
            }
        }

        // Les identifiants hors groupe sont ignorés (formulaire falsifié).
        $this->em->flush();

        return $bilan;
    }
}
