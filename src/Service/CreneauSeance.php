<?php

namespace App\Service;

use App\Entity\Groupe;
use App\Entity\Professeur;
use App\Entity\Salle;
use App\Entity\Seance;

/**
 * Créneau récurrent à vérifier (séance en cours de création/modification,
 * ou simple demande de disponibilité sur une date).
 */
final class CreneauSeance
{
    public const JOURS = [
        1 => 'Lundi',
        2 => 'Mardi',
        3 => 'Mercredi',
        4 => 'Jeudi',
        5 => 'Vendredi',
        6 => 'Samedi',
        7 => 'Dimanche',
    ];

    public function __construct(
        public readonly string $jourSemaine,
        public readonly \DateTimeImmutable $heureDebut,
        public readonly \DateTimeImmutable $heureFin,
        public readonly \DateTimeImmutable $dateDebut,
        public readonly \DateTimeImmutable $dateFin,
        public readonly ?Salle $salle = null,
        public readonly ?Professeur $professeur = null,
        public readonly ?Groupe $groupe = null,
        /** Identifiant de la séance modifiée (exclue de la recherche). */
        public readonly ?int $seanceId = null,
    ) {
        if (!\in_array($jourSemaine, self::JOURS, true)) {
            throw new \InvalidArgumentException('Jour de la semaine inconnu : ' . $jourSemaine);
        }

        if ($this->debut() >= $this->fin()) {
            throw new \InvalidArgumentException('L’heure de début doit précéder l’heure de fin.');
        }

        if ($dateDebut->format('Y-m-d') > $dateFin->format('Y-m-d')) {
            throw new \InvalidArgumentException('La date de début doit précéder la date de fin.');
        }
    }

    public static function fromSeance(Seance $seance): self
    {
        return new self(
            (string) $seance->getJourSemaine(),
            $seance->getHeureDebut(),
            $seance->getHeureFin(),
            $seance->getDateDebut(),
            $seance->getDateFin(),
            $seance->getSalle(),
            $seance->getProfesseur(),
            $seance->getGroupe(),
            $seance->getId(),
        );
    }

    /** Créneau ponctuel : une seule date. */
    public static function pourDate(
        \DateTimeImmutable $date,
        \DateTimeInterface $heureDebut,
        \DateTimeInterface $heureFin,
        ?Salle $salle = null
    ): self {
        return new self(
            self::JOURS[(int) $date->format('N')],
            \DateTimeImmutable::createFromInterface($heureDebut),
            \DateTimeImmutable::createFromInterface($heureFin),
            $date,
            $date,
            $salle,
        );
    }

    public function debut(): string
    {
        return $this->heureDebut->format('H:i:s');
    }

    public function fin(): string
    {
        return $this->heureFin->format('H:i:s');
    }
}
