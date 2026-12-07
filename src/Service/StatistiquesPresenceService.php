<?php

namespace App\Service;

use App\Entity\Professeur;
use App\Repository\AbsenceRepository;
use App\Repository\AnnulationSeanceRepository;
use App\Repository\EtudiantRepository;
use App\Repository\SeanceRepository;

final class StatistiquesPresenceService
{
    public function __construct(
        private SeanceRepository $seanceRepository,
        private EtudiantRepository $etudiantRepository,
        private AbsenceRepository $absenceRepository,
        private AnnulationSeanceRepository $annulationRepository,
    ) {
    }

    /**
     * Calcule les présences attendues à partir des séances réellement tenues,
     * de l'effectif des groupes et des absences enregistrées.
     *
     * @return array{
     *     du: \DateTimeImmutable,
     *     au: \DateTimeImmutable,
     *     seances: int,
     *     effectifAttendu: int,
     *     absences: int,
     *     presences: int,
     *     taux: float|null
     * }
     */
    public function pourProfesseur(
        Professeur $professeur,
        \DateTimeImmutable $du,
        \DateTimeImmutable $au
    ): array {
        $du = $du->setTime(0, 0);
        $au = $au->setTime(0, 0);
        $seances = $this->seanceRepository->findPourPeriode($du, $au, professeur: $professeur);
        $seanceIds = array_map(static fn ($seance): ?int => $seance->getId(), $seances);
        $absencesParOccurrence = $this->absenceRepository->compterParOccurrence($seanceIds, $du, $au);
        $annulations = $this->annulationRepository->findDatesAnnuleesParSeance($seanceIds, $du, $au);
        $groupes = [];

        foreach ($seances as $seance) {
            $groupe = $seance->getGroupe();
            if ($groupe !== null && $groupe->getId() !== null) {
                $groupes[$groupe->getId()] = $groupe;
            }
        }

        $effectifs = $this->etudiantRepository->compterParGroupes(array_values($groupes));
        $jourSemaine = [
            1 => 'Lundi',
            2 => 'Mardi',
            3 => 'Mercredi',
            4 => 'Jeudi',
            5 => 'Vendredi',
            6 => 'Samedi',
            7 => 'Dimanche',
        ];
        $nombreSeances = 0;
        $effectifAttendu = 0;
        $nombreAbsences = 0;

        for ($date = $du; $date <= $au; $date = $date->modify('+1 day')) {
            $dateCle = $date->format('Y-m-d');
            foreach ($seances as $seance) {
                if (
                    $seance->getJourSemaine() !== $jourSemaine[(int) $date->format('N')]
                    || $seance->getDateDebut()?->format('Y-m-d') > $dateCle
                    || $seance->getDateFin()?->format('Y-m-d') < $dateCle
                ) {
                    continue;
                }

                $id = $seance->getId();
                if ($id === null || isset($annulations[$id][$dateCle])) {
                    continue;
                }

                ++$nombreSeances;
                $effectifAttendu += $effectifs[$seance->getGroupe()?->getId()] ?? 0;
                $nombreAbsences += $absencesParOccurrence[$id . '_' . $dateCle] ?? 0;
            }
        }

        $presences = max(0, $effectifAttendu - $nombreAbsences);

        return [
            'du' => $du,
            'au' => $au,
            'seances' => $nombreSeances,
            'effectifAttendu' => $effectifAttendu,
            'absences' => $nombreAbsences,
            'presences' => $presences,
            'taux' => $effectifAttendu > 0 ? round($presences / $effectifAttendu * 100, 1) : null,
        ];
    }
}
