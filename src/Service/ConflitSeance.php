<?php

namespace App\Service;

use App\Entity\Seance;

/**
 * Séance existante qui chevauche un créneau sur au moins une occurrence active.
 */
final class ConflitSeance
{
    public const SALLE = 'salle';
    public const PROFESSEUR = 'professeur';
    public const GROUPE = 'groupe';

    /**
     * @param list<string> $ressources ressources partagées (SALLE, PROFESSEUR, GROUPE)
     * @param list<string> $dates      occurrences communes actives (Y-m-d)
     */
    public function __construct(
        public readonly Seance $seance,
        public readonly array $ressources,
        public readonly array $dates,
    ) {
    }

    public function concerne(string $ressource): bool
    {
        return \in_array($ressource, $this->ressources, true);
    }

    /** « Mathématiques – groupe G1 – Dupont Jean – salle B101 (Lundi 08:30-10:00) » */
    public function description(): string
    {
        $s = $this->seance;

        return sprintf(
            '%s – groupe %s – %s %s – salle %s (%s %s-%s)',
            $s->getMatiere()?->getNom() ?? '?',
            $s->getGroupe()?->getNom() ?? '?',
            $s->getProfesseur()?->getNom() ?? '?',
            $s->getProfesseur()?->getPrenom() ?? '',
            $s->getSalle()?->getNumero() ?? '?',
            $s->getJourSemaine(),
            $s->getHeureDebut()?->format('H:i'),
            $s->getHeureFin()?->format('H:i'),
        );
    }

    /** « le 05/01/2031, 12/01/2031, 19/01/2031 et 4 autre(s) date(s) » */
    public function datesFormatees(int $max = 3): string
    {
        $affichees = array_map(
            static fn (string $d): string => \DateTimeImmutable::createFromFormat('!Y-m-d', $d)->format('d/m/Y'),
            \array_slice($this->dates, 0, $max)
        );

        $texte = 'le ' . implode(', ', $affichees);
        $reste = \count($this->dates) - \count($affichees);

        if ($reste > 0) {
            $texte .= sprintf(' et %d autre(s) date(s)', $reste);
        }

        return $texte;
    }
}
