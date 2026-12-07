<?php

namespace App\Service;

use App\Entity\Seance;
use App\Repository\AnnulationSeanceRepository;

/**
 * Vérifie qu'une date correspond à une occurrence réelle et passée
 * d'une séance récurrente, et qu'elle n'a pas été annulée.
 * Partagé par la validation des absences (admin) et l'appel (professeur).
 */
class OccurrenceVerifier
{
    public function __construct(
        private AnnulationSeanceRepository $annulationRepository,
    ) {
    }

    /**
     * @return string|null message d'erreur, ou null si l'occurrence est valide
     */
    public function erreur(Seance $seance, \DateTimeInterface $date, ?\DateTimeInterface $aujourdhui = null): ?string
    {
        $ymd = $date->format('Y-m-d');
        $jour = CreneauSeance::JOURS[(int) $date->format('N')];

        if ($seance->getJourSemaine() !== $jour) {
            return sprintf(
                'Cette séance a lieu le %s : le %s est un %s.',
                mb_strtolower((string) $seance->getJourSemaine()),
                $date->format('d/m/Y'),
                mb_strtolower($jour)
            );
        }

        if (
            $ymd < $seance->getDateDebut()?->format('Y-m-d')
            || $ymd > $seance->getDateFin()?->format('Y-m-d')
        ) {
            return sprintf(
                'Le %s est en dehors de la période de la séance (du %s au %s).',
                $date->format('d/m/Y'),
                $seance->getDateDebut()?->format('d/m/Y'),
                $seance->getDateFin()?->format('d/m/Y')
            );
        }

        if ($ymd > ($aujourdhui ?? new \DateTimeImmutable('today'))->format('Y-m-d')) {
            return 'Impossible de saisir une absence pour une séance qui n’a pas encore eu lieu.';
        }

        $annulee = $this->annulationRepository->findOneBy([
            'seance' => $seance,
            'dateAnnulation' => \DateTimeImmutable::createFromInterface($date)->setTime(0, 0),
        ]);

        if ($annulee !== null) {
            return sprintf('La séance du %s a été annulée : aucune absence possible.', $date->format('d/m/Y'));
        }

        return null;
    }
}
